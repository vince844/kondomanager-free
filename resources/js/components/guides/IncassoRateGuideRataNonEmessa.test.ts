// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida dell'incasso dice quando «Conferma incasso» resta spento, che cosa segue un incasso su una rata non ancora emessa (permesso, con un
 * avviso sotto le rate) e che il riquadro «Crediti da riallineare» senza niente da scrivere si chiude.
 *
 * Che cosa NON copre: che il modulo faccia quello che la guida dice (`IncassoRateNewSenzaRighe.test.ts`, `IncassoRateNewRataNonEmessa.test.ts`,
 * `IncassoRateListRiallineamento.test.ts`).
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import IncassoRateGuide from './IncassoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };

function testo(): string {
    const w = mount(IncassoRateGuide, {
        props: { open: true },
        global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa } },
    });

    return w.text().replace(/\s+/g, ' ');
}

describe('IncassoRateGuide — il pulsante spento e la rata non ancora emessa', () => {
    test('«Conferma incasso» resta spento senza una rata spuntata e senza il debito ereditato', () => {
        const t = testo();

        expect(t).toContain('Quando «Conferma incasso» è spento');
        expect(t).toContain('nessuna rata spuntata, nemmeno a credito, e nessuna cifra sul debito ereditato');
        expect(t).not.toContain('tutta la cifra diventa anticipo e la conferma viene rifiutata');
        expect(t).toContain('tutta la cifra diventa anticipo e «Conferma incasso» resta spento finché non spunti una rata');
    });

    test('la rata non ancora emessa si può incassare, con le tre conseguenze', () => {
        const t = testo();

        expect(t).toContain('Incassare una rata non ancora emessa');
        expect(t).toContain('il piano non si ricalcola più: si emette com\'è');
        expect(t).toContain('dopo una vendita o una successione la rata resta di chi l\'ha pagata, e i giorni si pareggiano nel conguaglio');
        expect(t).toContain('finché non la emetti l\'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa»');
    });

    test('anche il credito preso da una rata non ancora emessa ferma il ricalcolo del piano', () => {
        expect(testo()).toContain('anche il credito preso da una rata non ancora emessa: il piano non si ricalcola più');
    });

    test('il riquadro «Crediti da riallineare» senza correzioni da scrivere si chiude, per chi lo chiude, e torna quando le voci cambiano', () => {
        expect(testo()).toContain('Il riquadro «Crediti da riallineare», quando non ha niente da scrivere né rate da emettere, si chiude con «Chiudi»: solo per te, e torna da solo quando le voci cambiano.');
    });
});
