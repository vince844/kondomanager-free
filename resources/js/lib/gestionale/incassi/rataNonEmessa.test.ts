// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 861: l'avviso c'è anche quando il credito si preleva da una rata non ancora emessa. Da quel momento il piano non si ricalcola più, come
 * quando il versamento va su una rata non emessa; l'estratto conto lì non mostra nessun versamento, e il punto che ne parla non c'è.
 */

import { describe, expect, test } from 'vitest';
import { avvisoRataNonEmessa } from './rataNonEmessa';

const rata = (descrizione: string, pregresso = false) => ({ descrizione, pregresso });
const PIANO = 'Ordinaria 2026';
const RICALCOLO = 'Dopo questo incasso il piano non si ricalcola più: si emette com\'è.';

describe('il credito preso da una rata non emessa', () => {
    test('solo prelievo: il titolo dice da dove viene, e i punti sono due', () => {
        expect(avvisoRataNonEmessa([], [rata(`Rata n.3 - ${PIANO}`)])).toEqual({
            titolo: 'Il credito viene dalla rata 3, non ancora emessa',
            punti: [RICALCOLO, 'Quando emetti la rata, il credito preso qui resta usato: non torna disponibile.'],
        });
    });

    test('due rate da cui si preleva, e il saldo pregresso con il suo nome', () => {
        expect(avvisoRataNonEmessa([], [rata(`Rata n.3 - ${PIANO}`), rata(`Rata n.4 - ${PIANO}`)])?.titolo)
            .toBe('Il credito viene dalle rate 3 e 4, non ancora emesse');
        expect(avvisoRataNonEmessa([], [rata(`Saldo Pregresso - ${PIANO}`, true)])?.titolo)
            .toBe('Il credito viene dalla rata del saldo pregresso, non ancora emessa');
        expect(avvisoRataNonEmessa([], [rata(`Rata n.1 - ${PIANO}`), rata('Rata n.1 - Lavori del tetto')])).toEqual({
            titolo: 'Il credito viene da 2 delle rate scelte, non ancora emesse',
            punti: [
                'Dopo questo incasso i piani non si ricalcolano più: si emettono come sono.',
                'Quando emetti le rate, il credito preso qui resta usato: non torna disponibile.',
            ],
        });
    });

    test('versamento e prelievo insieme: un avviso solo, con i due titoli in uno', () => {
        expect(avvisoRataNonEmessa([rata(`Rata n.2 - ${PIANO}`)], [rata(`Rata n.3 - ${PIANO}`)])).toEqual({
            titolo: 'La rata 2 non è ancora emessa, e il credito viene dalla rata 3, non ancora emessa',
            punti: [
                RICALCOLO,
                'Se poi registri una vendita o una successione, la rata resta di chi l\'ha pagata e i giorni si pareggiano nel conguaglio.',
                'Finché non la emetti, l\'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa».',
                'Quando emetti la rata, il credito preso qui resta usato: non torna disponibile.',
            ],
        });
    });

    test('senza prelievo l\'avviso è quello di prima; senza niente non c\'è', () => {
        expect(avvisoRataNonEmessa([rata(`Rata n.2 - ${PIANO}`)])?.punti).toHaveLength(3);
        expect(avvisoRataNonEmessa([], [])).toBeNull();
    });
});
