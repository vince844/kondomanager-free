// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le date del nuovo esercizio nel passo «Le date» dell'apertura (decisione 1091): il server le propone dal giorno dopo la fine dell'esercizio in corso,
 * per dodici mesi; l'amministratore le cambia. Qui, senza chiamare il server:
 *
 * - l'etichetta del periodo («2027», o «2027/2028» per un periodo che sta in due anni), come `EsercizioDaAprireException::prossimoDopo` lato server;
 * - quanto dura il periodo, in mesi interi e giorni;
 * - il controllo: un motivo che ferma «Avanti» (le date mancano, l'ultimo giorno viene prima del primo, il nuovo comincia prima che finisca il
 *   precedente: le sovrapposizioni si rifiutano, decisione 858) e gli avvisi che non fermano (il periodo non è di dodici mesi; restano giorni senza
 *   esercizio dopo la fine del precedente).
 *
 * Un giorno senza esercizio fra due esercizi va nell'esercizio in corso, al suo primo giorno (`EsercizioDellaData::per`, caso (d)): l'avviso lo dice.
 * Le date sono `aaaa-mm-gg` e si contano sui numeri, in UTC, senza l'ora (`lib/giorno.ts`).
 */
import { giornoItaliano, piuGiorni } from '@/lib/giorno';

const ISO = /^\d{4}-\d{2}-\d{2}$/;

const valida = (data: string | null | undefined): data is string => !!data && ISO.test(data.slice(0, 10));

const anno = (data: string) => Number(data.slice(0, 4));

/** «2027», o «2027/2028» per un periodo che tocca due anni; vuota senza le due date. */
export function etichettaDelPeriodo(dal: string | null | undefined, al: string | null | undefined): string {
    if (!valida(dal) || !valida(al)) return '';

    return anno(dal) === anno(al) ? String(anno(dal)) : `${anno(dal)}/${anno(al)}`;
}

const due = (n: number) => String(n).padStart(2, '0');

/** Il giorno N mesi dopo: lo stesso numero del giorno, o l'ultimo del mese quando quel mese è più corto (il 31/01 più un mese è il 28/02). */
function piuMesi(data: string, mesi: number): string {
    const [a, m, g] = data.slice(0, 10).split('-').map(Number);
    const primo = new Date(Date.UTC(a, m - 1 + mesi, 1));
    const ultimo = new Date(Date.UTC(primo.getUTCFullYear(), primo.getUTCMonth() + 1, 0)).getUTCDate();

    return `${primo.getUTCFullYear()}-${due(primo.getUTCMonth() + 1)}-${due(Math.min(g, ultimo))}`;
}

/**
 * L'esempio della «i» accanto ad «Al»: un condominio che cambia anno accorcia il primo a dieci mesi, a partire dal primo giorno scritto nel modulo (in un
 * anno a cavallo l'anno solare dell'uscente più uno darebbe un periodo falso). La fine e il primo giorno del prossimo; null senza una data valida.
 */
export function esempioDiDieciMesi(dal: string | null | undefined): { fine: string; prossimo: string } | null {
    if (!valida(dal)) return null;
    const prossimo = piuMesi(dal, 10);

    return { fine: piuGiorni(prossimo, -1), prossimo };
}

/** I giorni da `da` ad `a`, contando `a` e non `da` (dal 31/12 al 01/01: 1). */
function giorniFra(da: string, a: string): number {
    const [a1, m1, g1] = da.slice(0, 10).split('-').map(Number);
    const [a2, m2, g2] = a.slice(0, 10).split('-').map(Number);

    return Math.round((Date.UTC(a2, m2 - 1, g2) - Date.UTC(a1, m1 - 1, g1)) / 86_400_000);
}

/** Quanto dura il periodo, estremi compresi: i mesi interi e i giorni che restano. Null senza le date o con l'ultimo giorno prima del primo. */
export function durataDelPeriodo(dal: string | null | undefined, al: string | null | undefined): { mesi: number; giorni: number } | null {
    if (!valida(dal) || !valida(al) || al.slice(0, 10) < dal.slice(0, 10)) return null;
    let mesi = 0;
    while (mesi < 1200 && piuGiorni(piuMesi(dal, mesi + 1), -1) <= al.slice(0, 10)) mesi++;
    const fineDeiMesi = piuGiorni(piuMesi(dal, mesi), -1);

    return { mesi, giorni: giorniFra(fineDeiMesi, al) };
}

const quanti = (n: number, uno: string, tanti: string) => `${n} ${n === 1 ? uno : tanti}`;

/** «10 mesi», «9 mesi e 20 giorni», «1 giorno». */
function durataInParole(d: { mesi: number; giorni: number }): string {
    if (d.mesi === 0) return quanti(d.giorni, 'giorno', 'giorni');
    if (d.giorni === 0) return quanti(d.mesi, 'mese', 'mesi');

    return `${quanti(d.mesi, 'mese', 'mesi')} e ${quanti(d.giorni, 'giorno', 'giorni')}`;
}

export interface ControlloDelleDate {
    /** Il motivo per cui «Avanti» resta spento; null se le date si possono mandare. */
    ferma: string | null;
    /** Gli avvisi che non fermano. */
    avvisi: string[];
}

/**
 * Il controllo delle date del nuovo esercizio, rispetto alla fine dell'esercizio in corso (`fineUscente`). `inizioUscente` serve solo all'etichetta
 * dell'uscente nella frase («il 2026», «il 2026/2027»); senza, l'anno della sua fine. Con `conIlBuco: false` i giorni senza esercizio non si dicono qui:
 * li dice il server (`proposta.buco`, con `avvisoDelBuco`).
 */
export function controlloDelleDate(fineUscente: string, dal: string | null | undefined, al: string | null | undefined, inizioUscente?: string | null,
    opzioni: { conIlBuco?: boolean } = {}): ControlloDelleDate {
    if (!valida(dal) || !valida(al)) return { ferma: 'Scrivi il primo e l\'ultimo giorno del nuovo esercizio.', avvisi: [] };
    const primo = dal.slice(0, 10);
    const ultimo = al.slice(0, 10);
    if (ultimo < primo) return { ferma: `L'ultimo giorno (${giornoItaliano(ultimo)}) viene prima del primo (${giornoItaliano(primo)}).`, avvisi: [] };

    const fine = fineUscente.slice(0, 10);
    const uscente = valida(inizioUscente) ? etichettaDelPeriodo(inizioUscente, fine) : String(anno(fine));
    const dopoLaFine = piuGiorni(fine, 1);
    if (primo <= fine) {
        return {
            ferma: `Il nuovo esercizio comincerebbe il ${giornoItaliano(primo)}, prima che finisca il ${uscente} (${giornoItaliano(fine)}): i due si sovrapporrebbero. `
                + `Comincia dal ${giornoItaliano(dopoLaFine)} in poi.`,
            avvisi: [],
        };
    }

    const nuovo = etichettaDelPeriodo(primo, ultimo);
    const avvisi: string[] = [];
    const durata = durataDelPeriodo(primo, ultimo)!;
    if (!(durata.mesi === 12 && durata.giorni === 0)) {
        const invece = durata.giorni === 0 ? 'invece di dodici' : 'invece di dodici mesi';
        avvisi.push(`Il ${nuovo} dura ${durataInParole(durata)} ${invece}: va bene se il condominio cambia periodo. Non ti ferma.`);
    }
    if (primo > dopoLaFine && opzioni.conIlBuco !== false) {
        const ultimoDelBuco = piuGiorni(primo, -1);
        avvisi.push(ultimoDelBuco === dopoLaFine
            ? `Il ${giornoItaliano(dopoLaFine)} non c'è un esercizio: una registrazione di quel giorno va nel ${nuovo}, al ${giornoItaliano(primo)}. Non ti ferma.`
            : `Dal ${giornoItaliano(dopoLaFine)} al ${giornoItaliano(ultimoDelBuco)} non c'è un esercizio: una registrazione di quei giorni va nel ${nuovo}, `
                + `al ${giornoItaliano(primo)}. Non ti ferma.`);
    }

    return { ferma: null, avvisi };
}

/**
 * I giorni senza esercizio fra l'uscente e quello che c'è già (decisione 1150): il server li manda in `proposta.buco` (`dal`, `al`, aaaa-mm-gg).
 * L'avviso non ferma: le registrazioni di quei giorni vanno nel nuovo esercizio, al suo primo giorno, e le date si correggono dopo l'apertura.
 */
export function avvisoDelBuco(buco: { dal: string; al: string }, nuovo: string): string {
    const dal = buco.dal.slice(0, 10);
    const al = buco.al.slice(0, 10);
    const dopo = giornoItaliano(piuGiorni(al, 1));

    return dal === al
        ? `Il ${giornoItaliano(dal)} nessun esercizio: le registrazioni di quel giorno vanno nel ${nuovo} al ${dopo}. Le date si correggono dopo l'apertura.`
        : `Dal ${giornoItaliano(dal)} al ${giornoItaliano(al)} nessun esercizio: le registrazioni di quei giorni vanno nel ${nuovo} al ${dopo}. `
            + 'Le date si correggono dopo l\'apertura.';
}
