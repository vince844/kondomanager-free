// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scalo dell'acconto nella finestra dell'emissione (decisione 1311, Coda 1042, bozza 6 C): le persone che hanno un acconto nella gestione del piano, con la
 * casella già spuntata. Le cifre le scrive il server (`EmissioneRateController::accontiDaScalare`); qui la frase di testa e la scelta delle caselle.
 */

export interface PersonaConAcconto {
    anagrafica_id: number;
    nome: string;
    acconto: number;
    acconto_formattato: string;
    data: string | null;
    data_formattata: string | null;
    chiede: number;
    chiede_formattato: string;
    scalato: number;
    resta: number;
    resta_formattato: string;
    /** I numeri delle rate scelte che chiedono qualcosa alla persona, in ordine (Coda 1193). */
    rate: number[];
    /** Quanto delle rate scelte è già pagato, in centesimi: con una cifra sopra zero la frase dice «chiede ancora». */
    pagato: number;
    /** Se, emesse senza lo scalo le rate scelte, l'acconto andrebbe ancora a una rata da emettere: la stessa lettura della stampa «Solo quanto resta». */
    rata_dopo: boolean;
}

/** «2 persone hanno un acconto, € 450,00 in tutto: lo scalo dalle loro rate?» */
export function fraseDiTesta(persone: PersonaConAcconto[], euro: (centesimi: number) => string): string {
    const n = persone.length;
    const totale = persone.reduce((s, p) => s + p.acconto, 0);

    return `${n === 1 ? '1 persona ha un acconto' : `${n} persone hanno un acconto`}, ${euro(totale)} in tutto: ${n === 1 ? 'lo scalo dalle sue rate?' : 'lo scalo dalle loro rate?'}`;
}

/** «a», «a e b», «a, b e c». */
function inFila(parti: string[]): string {
    return parti.length > 1 ? `${parti.slice(0, -1).join(', ')} e ${parti[parti.length - 1]}` : (parti[0] ?? '');
}

/**
 * La frase sotto la casella tolta (Coda 1193, decisione 1603 (2)): la rata resta intera. Il programma non sa se lo scadenziario «Solo quanto resta» è
 * stato dato, né quando, né da quale rata toglieva l'acconto (la stampa legge lo stato di oggi): la frase non lo dice, avverte che se lo toglieva da
 * queste rate la cifra data non vale più. Il caso: Rossi ha € 100,00 di acconto e la 3ª chiede € 250,00; tolta la spunta, «La 3ª di Mario Rossi resta
 * € 250,00. Se lo scadenziario «Solo quanto resta» che hai dato toglieva l'acconto da questa rata, quella cifra non vale più. L'acconto resta per la
 * sua prossima rata.» («sua» vale per Mario Rossi, per Anna Bianchi e per una società: l'anagrafica non dice quale.) Con una parte già
 * pagata la rata «chiede ancora». L'ultima frase dice se c'è una rata da cui toglierlo.
 */
export function fraseSenzaLoScalo(p: PersonaConAcconto): string {
    const rate = p.rate ?? [];
    const dopo = p.rata_dopo
        ? 'L\'acconto resta per la sua prossima rata.'
        : 'L\'acconto resta a suo credito: non c\'è un\'altra rata da emettere da cui toglierlo.';
    const parziale = (p.pagato ?? 0) > 0;
    const scadenziario = 'Se lo scadenziario «Solo quanto resta» che hai dato toglieva l\'acconto';
    if (rate.length > 1) {
        const chi = inFila(rate.map((n, i) => `${i === 0 ? 'La' : 'la'} ${n}ª`));

        return `${chi} di ${p.nome} ${parziale ? 'chiedono ancora' : 'restano'} ${p.chiede_formattato} in tutto. ${scadenziario} da queste rate, quelle cifre non valgono più. ${dopo}`;
    }

    return `${rate.length ? `La ${rate[0]}ª` : 'La rata'} di ${p.nome} ${parziale ? 'chiede ancora' : 'resta'} ${p.chiede_formattato}. ${scadenziario} da questa rata, quella cifra non vale più. ${dopo}`;
}

/** Tutte spuntate di serie: chi ha versato in anticipo si aspetta di trovarlo scalato. */
export function spuntateDiSerie(persone: PersonaConAcconto[]): number[] {
    return persone.map((p) => p.anagrafica_id);
}

/** Quanto sarà scalato in tutto con le caselle spuntate, in centesimi. */
export function totaleScalato(persone: PersonaConAcconto[], spuntate: number[]): number {
    return persone.filter((p) => spuntate.includes(p.anagrafica_id)).reduce((s, p) => s + p.scalato, 0);
}
