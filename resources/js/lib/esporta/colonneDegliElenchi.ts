// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans } from 'laravel-vue-i18n';

/**
 * Le colonne di ogni elenco per la finestra della stampa (decisione 1466): le stesse del server (`ColonneCondomini`, `ColonneAnagrafiche`,
 * `ColonneFornitori`), con le stesse etichette (`*.in_blocco.csv`), e il valore che una riga della pagina dà a ogni colonna, per il foglio in
 * miniatura e per l'esempio sotto il nome sul telefono. La prima colonna è il nome. Funzioni, non costanti: le etichette si leggono nella lingua di ora.
 */

export type RigaDellaPagina = Record<string, unknown>;

export interface ColonnaDaStampare {
    chiave: string;
    etichetta: string;
    /** Quanto è larga sul foglio, rispetto alle altre scelte: gli stessi pesi del server (`PESI`), così il foglio in piccolo ha le colonne del PDF. */
    peso: number;
    valore: (riga: RigaDellaPagina) => string;
}

function testo(valore: unknown): string {
    return valore === null || valore === undefined ? '' : String(valore).trim();
}

/** «Via Roma 1, 20100 Milano (MI)», senza i pezzi che mancano: come `ColonneElenco::indirizzo` sul server. */
export function indirizzoCompleto(via: unknown, cap: unknown, comune: unknown, provincia: unknown): string {
    let luogo = [testo(cap), testo(comune)].filter((p) => p !== '').join(' ');
    if (testo(provincia) !== '') luogo = `${luogo} (${testo(provincia)})`.trim();

    return [testo(via), luogo].filter((p) => p !== '').join(', ');
}

function campo(chiave: string): (riga: RigaDellaPagina) => string {
    return (riga) => testo(riga[chiave]);
}

function nomi(elenco: unknown, proprieta: string): string {
    if (!Array.isArray(elenco)) return '';

    return elenco
        .map((voce) => testo((voce as Record<string, unknown>)?.[proprieta]))
        .filter((n) => n !== '')
        .sort((a, b) => a.localeCompare(b, 'it'))
        .join(', ');
}

export function colonneCondomini(): ColonnaDaStampare[] {
    const e = (c: string) => trans(`condomini.in_blocco.csv.${c}`);

    return [
        { chiave: 'nome', etichetta: e('nome'), peso: 24, valore: campo('nome') },
        { chiave: 'codice', etichetta: e('codice'), peso: 10, valore: campo('codice_identificativo') },
        { chiave: 'codice_fiscale', etichetta: e('codice_fiscale'), peso: 14, valore: campo('codice_fiscale') },
        { chiave: 'indirizzo', etichetta: e('indirizzo'), peso: 28, valore: (r) => indirizzoCompleto(r.indirizzo, r.cap, r.comune, r.provincia) },
        { chiave: 'email', etichetta: e('email'), peso: 18, valore: campo('email') },
        { chiave: 'persone', etichetta: e('persone'), peso: 6, valore: (r) => (Array.isArray(r.anagrafiche) ? String(r.anagrafiche.length) : '') },
    ];
}

export function colonneAnagrafiche(): ColonnaDaStampare[] {
    const e = (c: string) => trans(`anagrafiche.in_blocco.csv.${c}`);

    return [
        { chiave: 'nome', etichetta: e('nome'), peso: 16, valore: campo('nome') },
        { chiave: 'codice_fiscale', etichetta: e('codice_fiscale'), peso: 13, valore: campo('codice_fiscale') },
        { chiave: 'indirizzo', etichetta: e('indirizzo'), peso: 20, valore: campo('indirizzo') },
        { chiave: 'email', etichetta: e('email'), peso: 17, valore: campo('email') },
        { chiave: 'pec', etichetta: e('pec'), peso: 17, valore: campo('pec') },
        { chiave: 'telefono', etichetta: e('telefono'), peso: 11, valore: campo('telefono') },
        { chiave: 'cellulare', etichetta: e('cellulare'), peso: 11, valore: campo('cellulare') },
        { chiave: 'condomini', etichetta: e('condomini'), peso: 22, valore: (r) => nomi(r.condomini, 'nome') },
    ];
}

export function colonneFornitori(): ColonnaDaStampare[] {
    const e = (c: string) => trans(`fornitori.in_blocco.csv.${c}`);

    return [
        { chiave: 'ragione_sociale', etichetta: e('ragione_sociale'), peso: 18, valore: campo('ragione_sociale') },
        { chiave: 'partita_iva', etichetta: e('partita_iva'), peso: 11, valore: campo('partita_iva') },
        { chiave: 'codice_fiscale', etichetta: e('codice_fiscale'), peso: 13, valore: campo('codice_fiscale') },
        { chiave: 'categoria', etichetta: e('categoria'), peso: 11, valore: (r) => testo((r.categoria as Record<string, unknown> | null | undefined)?.name) },
        { chiave: 'indirizzo', etichetta: e('indirizzo'), peso: 20, valore: (r) => indirizzoCompleto(r.indirizzo, r.cap, r.comune, r.provincia) },
        { chiave: 'email', etichetta: e('email'), peso: 16, valore: campo('email') },
        { chiave: 'pec', etichetta: e('pec'), peso: 16, valore: campo('pec') },
        { chiave: 'telefono', etichetta: e('telefono'), peso: 10, valore: campo('telefono') },
        { chiave: 'cellulare', etichetta: e('cellulare'), peso: 10, valore: campo('cellulare') },
    ];
}
