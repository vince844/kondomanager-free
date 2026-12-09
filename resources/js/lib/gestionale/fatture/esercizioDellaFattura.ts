// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { MOMENTI_DELL_ESERCIZIO } from '@/lib/gestionale/esercizi/constants';
import { nominato } from '@/lib/gestionale/esercizi/nomeDellEsercizio';
import type { MomentoDellEsercizio } from '@/types/gestionale/esercizi';

/**
 * L'esercizio della fattura e della nota di credito dalla data (decisione 1097): la pagina propone, fra gli esercizi in cui si scrive (l'in corso e il
 * terminato), quello che contiene la data di competenza, e l'amministratore può cambiarlo fra i due. La data di competenza è la fine del «Costo
 * maturato» se c'è un periodo, altrimenti la data del documento. Una data che non cade in nessuno dei due non propone niente: il server la rifiuta o la
 * porta al primo giorno dell'in corso, come prima.
 *
 * Il giorno della scrittura nell'esercizio scelto lo decide il server (`FatturaPassivaService::giornoNelGiornale`); qui non si ripete.
 */

/** Un esercizio come lo manda il server alla pagina: le date possono arrivare con l'ora (`2026-11-01T00:00:00.000000Z`). */
export interface EsercizioDellaFattura {
    id: number;
    nome: string;
    stato: string;
    data_inizio?: string | null;
    data_fine?: string | null;
}

/** Gli esercizi in cui si scrive (`Esercizio::SCRIVIBILI`). */
const SCRIVIBILI = ['aperto', 'terminato'];

const giorno = (valore: string | null | undefined): string | null => (valore && /^\d{4}-\d{2}-\d{2}/.test(valore) ? valore.substring(0, 10) : null);

/** Gli scrivibili con le date, l'in corso per primo. */
const scrivibili = (esercizi: EsercizioDellaFattura[]): EsercizioDellaFattura[] =>
    (esercizi ?? [])
        .filter((e) => SCRIVIBILI.includes(e.stato) && giorno(e.data_inizio) !== null && giorno(e.data_fine) !== null)
        .sort((a, b) => (a.stato === 'aperto' ? -1 : 0) - (b.stato === 'aperto' ? -1 : 0) || giorno(b.data_inizio)!.localeCompare(giorno(a.data_inizio)!));

/**
 * La data che decide l'esercizio: la fine del «Costo maturato» quando c'è un periodo (la fine c'è ed è diversa dall'inizio: un giorno solo è la delibera
 * o i lavori ordinati, come in `CompetenzaFattura`), altrimenti la data del documento.
 */
export function dataCheDecide(
    dataDocumento: string | null | undefined,
    competenzaDal: string | null | undefined,
    competenzaAl: string | null | undefined,
): { data: string; daMaturato: boolean } | null {
    const al = giorno(competenzaAl);
    if (al !== null && giorno(competenzaDal) !== al) return { data: al, daMaturato: true };
    const documento = giorno(dataDocumento);

    return documento === null ? null : { data: documento, daMaturato: false };
}

/** Lo scrivibile che contiene la data, estremi compresi; l'in corso se fossero due; nessuno se la data non cade in uno scrivibile. */
export function esercizioDellaData(esercizi: EsercizioDellaFattura[], data: string | null | undefined): EsercizioDellaFattura | null {
    const d = giorno(data);
    if (d === null) return null;

    return scrivibili(esercizi).find((e) => giorno(e.data_inizio)! <= d && d <= giorno(e.data_fine)!) ?? null;
}

const statoInParole = (stato: string): string => (MOMENTI_DELL_ESERCIZIO[stato as MomentoDellEsercizio]?.label ?? stato).toLowerCase();

export interface RigaDellEsercizio {
    frase: string;
    /** L'esercizio in cui il pulsante mette il documento; null quando non si sposta. */
    verso: EsercizioDellaFattura | null;
    pulsante: string | null;
}

/**
 * La riga vicino alla data: dove va il documento e il modo di cambiarlo. Solo con due scrivibili (prima dell'apertura del nuovo esercizio non c'è niente
 * da scegliere) e con la data in uno dei due.
 * - Il documento nell'esercizio della data: «La data è dell'«Esercizio 2025/2026», terminato: la fattura va lì.» [Mettila nell'«Esercizio 2026/2027»]
 * - Nell'altro: «La data è dell'«Esercizio 2025/2026», terminato; la fattura va nell'«Esercizio 2026/2027», in corso.» [Mettila nell'«Esercizio 2025/2026»]
 * - Con il periodo del «Costo maturato» la frase parla della sua fine: «Il «Costo maturato» finisce nell'«Esercizio 2025/2026», terminato: …».
 * - `spostabile` falso (la modifica di una fattura che non si sposta: con pagamenti o in un piano rate, decisione 1097): la riga solo quando
 *   la data è dell'altro, senza pulsante, con il `motivo` del server che dice che cosa fare prima.
 */
export function rigaDellEsercizio(opzioni: {
    esercizi: EsercizioDellaFattura[];
    esercizioId: number | null | undefined;
    dataDocumento: string | null | undefined;
    competenzaDal: string | null | undefined;
    competenzaAl: string | null | undefined;
    notaDiCredito: boolean;
    spostabile: boolean;
    /** Perché la modifica non sposta questa fattura, come lo dice il server (`FatturaPassivaService::motivoBloccoSpostamento`). */
    motivo?: string | null;
}): RigaDellEsercizio | null {
    const possibili = scrivibili(opzioni.esercizi);
    if (possibili.length < 2) return null;
    const decide = dataCheDecide(opzioni.dataDocumento, opzioni.competenzaDal, opzioni.competenzaAl);
    const dellaData = decide ? esercizioDellaData(possibili, decide.data) : null;
    if (!decide || !dellaData) return null;

    const documento = opzioni.notaDiCredito ? 'la nota di credito' : 'la fattura';
    const soggetto = decide.daMaturato
        ? `Il «Costo maturato» finisce ${nominato(dellaData.nome, 'nel')}, ${statoInParole(dellaData.stato)}`
        : `La data è ${nominato(dellaData.nome, 'del')}, ${statoInParole(dellaData.stato)}`;
    const scelto = possibili.find((e) => e.id === opzioni.esercizioId) ?? null;
    const pulsante = (verso: EsercizioDellaFattura | null) => (verso ? `Mettila ${nominato(verso.nome, 'nel')}` : null);

    if (scelto?.id === dellaData.id) {
        if (!opzioni.spostabile) return null;
        const altro = possibili.find((e) => e.id !== dellaData.id) ?? null;

        return { frase: `${soggetto}: ${documento} va lì.`, verso: altro, pulsante: pulsante(altro) };
    }
    if (!scelto) {
        return { frase: `${soggetto}.`, verso: opzioni.spostabile ? dellaData : null, pulsante: opzioni.spostabile ? pulsante(dellaData) : null };
    }
    if (!opzioni.spostabile) {
        const resta = `${soggetto}; ${documento} resta ${nominato(scelto.nome, 'nel')}, ${statoInParole(scelto.stato)}`;

        return {
            frase: opzioni.motivo ? `${resta}. ${opzioni.motivo}` : `${resta}: la modifica non cambia l'esercizio.`,
            verso: null,
            pulsante: null,
        };
    }

    return { frase: `${soggetto}; ${documento} va ${nominato(scelto.nome, 'nel')}, ${statoInParole(scelto.stato)}.`, verso: dellaData, pulsante: pulsante(dellaData) };
}
