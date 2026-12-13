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
}

/** «2 persone hanno un acconto, € 450,00 in tutto: lo scalo dalle loro rate?» */
export function fraseDiTesta(persone: PersonaConAcconto[], euro: (centesimi: number) => string): string {
    const n = persone.length;
    const totale = persone.reduce((s, p) => s + p.acconto, 0);

    return `${n === 1 ? '1 persona ha un acconto' : `${n} persone hanno un acconto`}, ${euro(totale)} in tutto: ${n === 1 ? 'lo scalo dalle sue rate?' : 'lo scalo dalle loro rate?'}`;
}

/** Tutte spuntate di serie: chi ha versato in anticipo si aspetta di trovarlo scalato. */
export function spuntateDiSerie(persone: PersonaConAcconto[]): number[] {
    return persone.map((p) => p.anagrafica_id);
}

/** Quanto sarà scalato in tutto con le caselle spuntate, in centesimi. */
export function totaleScalato(persone: PersonaConAcconto[], spuntate: number[]): number {
    return persone.filter((p) => spuntate.includes(p.anagrafica_id)).reduce((s, p) => s + p.scalato, 0);
}
