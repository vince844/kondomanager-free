// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Rimborsa l'acconto» su un acconto fatto di due parti (decisione 1365 (2)): la parte utile, che le rate di quest'anno possono scalare, e quella versata
 * per le rate dell'anno dopo. La finestra propone la divisione (prima l'utile, poi l'anno dopo) e l'amministratore la può cambiare: qui le cifre e le
 * frasi, in centesimi interi. Il server ricontrolla gli stessi limiti (`RimborsaAccontoAction`) e senza la divisione non rimborsa.
 */

type Euro = (centesimi: number) => string;

/** L'acconto ha tutte e due le parti: solo allora la finestra chiede la divisione. */
export function dueParti(acconto: { utile: number; anno_dopo: number }): boolean {
    return acconto.utile > 0 && acconto.anno_dopo > 0;
}

/** «per il 2027», o «per l'anno dopo» se l'anno non si sa. */
export function perLAnnoDopo(anno: string | null | undefined): string {
    const pulito = (anno ?? '').trim();

    return pulito === '' ? 'per l\'anno dopo' : `per il ${pulito}`;
}

/** La divisione consigliata, prima l'acconto utile e poi quello per l'anno dopo: quanto viene da quello per l'anno dopo. */
export function propostaDellAnnoDopo(importo: number, utile: number, annoDopo: number): number {
    return Math.min(Math.max(0, annoDopo), Math.max(0, importo - Math.max(0, utile)));
}

/** Perché la divisione scritta non va, con che cosa fare; null se va. Gli stessi limiti e le stesse frasi del server. */
export function rifiutoDellaDivisione(importo: number, diCui: number, utile: number, annoDopo: number, per: string, euro: Euro): string | null {
    if (diCui < 0) {
        return `Quanto viene dall'acconto ${per} non può essere sotto zero.`;
    }
    if (diCui > annoDopo) {
        return `Dall'acconto ${per} puoi rimborsare al massimo ${euro(annoDopo)}: è quanto ne resta.`;
    }
    if (diCui > importo) {
        return `Quanto viene dall'acconto ${per} non può superare il rimborso, ${euro(importo)}.`;
    }
    if (importo - diCui > utile) {
        return `Dall'acconto utile puoi rimborsare al massimo ${euro(utile)}: scrivi almeno ${euro(importo - utile)} da quello ${per}.`;
    }

    return null;
}

/** «€ 100,00 dall'acconto utile e € 20,00 da quello per il 2027»; con una parte a zero, l'altra sola. */
export function fraseDellaDivisione(importo: number, diCui: number, per: string, euro: Euro): string {
    const dallUtile = importo - diCui;
    if (diCui <= 0) {
        return `${euro(dallUtile)} dall'acconto utile, niente da quello ${per}`;
    }
    if (dallUtile <= 0) {
        return `${euro(diCui)} dall'acconto ${per}, niente da quello utile`;
    }

    return `${euro(dallUtile)} dall'acconto utile e ${euro(diCui)} da quello ${per}`;
}
