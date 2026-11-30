// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della regolazione immediata (`RegolazioneImmediataGuide.vue`) e il residuo del capitolo.
 *
 * La guida diceva «Il capitolo mostra il suo residuo e il movimento pesa sul budget come ogni spesa.»: la prima metà è falsa, perché il menu del capitolo
 * della regolazione non riceve un residuo (solo id, nome, capitolo padre ed etichetta) e la pagina non ne nomina uno, mentre la fattura lo mostra per ogni
 * voce. La seconda metà è vera: la regolazione alza il consuntivo della voce e il residuo che la fattura mostra scende della stessa cifra
 * (`Beta53RegolazioneResiduoTest`, che firma la frase nuova con il codice).
 *
 * Si monta la guida con i segnaposto del foglio e si legge il testo con gli spazi normalizzati; la guida è solo in italiano.
 *
 * I test che cominciano con «controprova» sono verdi prima e dopo la correzione.
 *
 * Cosa resta scoperto: la regolazione oltre il preventivo, che si registra senza chiedere di motivare lo sforo come fa la fattura (la guida non lo dice);
 * la descrizione in testa alla pagina della regolazione («budget e riparto funzionano come per una fattura»); il tema scuro.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import RegolazioneImmediataGuide from './RegolazioneImmediataGuide.vue';

function testoDellaGuida(): string {
    const w = mount(RegolazioneImmediataGuide, {
        props: { open: true },
        global: {
            stubs: {
                Sheet: { template: '<div><slot /></div>' }, SheetContent: { template: '<div><slot /></div>' }, SheetHeader: { template: '<div><slot /></div>' },
                SheetTitle: { template: '<div><slot /></div>' }, SheetDescription: { template: '<div><slot /></div>' },
            },
        },
    });

    return w.text().replace(/\s+/g, ' ');
}

describe('RegolazioneImmediataGuide — il residuo del capitolo', () => {
    test('la guida dice che il capitolo non mostra il residuo, a differenza della fattura, e che la spesa alza il consuntivo della voce', () => {
        expect(testoDellaGuida()).toContain('Il capitolo non mostra il residuo, a differenza della fattura: la spesa alza il consuntivo della voce.');
    });

    test('la guida non dice che il capitolo mostra il suo residuo', () => {
        expect(testoDellaGuida()).not.toContain('mostra il suo residuo');
    });

    test('controprova — la guida dice ancora che il capitolo è sempre una voce di spesa e che i fondi non compaiono fra le casse', () => {
        const testo = testoDellaGuida();

        expect(testo).toContain('Il capitolo è sempre una voce di spesa: un\'entrata non si registra qui, perché la regolazione è un\'uscita di cassa.');
        expect(testo).toContain('I fondi non compaiono fra le casse');
    });
});

/** Il testo di tutte le schede della guida («A cosa serve», «Quando NO», «Correzioni»), non solo di quella aperta. */
function testoDiTutteLeSchede(): string {
    const pannello = { template: '<div><slot /></div>' };
    const w = mount(RegolazioneImmediataGuide, {
        props: { open: true },
        global: {
            stubs: {
                Sheet: pannello, SheetContent: pannello, SheetHeader: pannello, SheetTitle: pannello, SheetDescription: pannello,
                Tabs: pannello, TabsList: pannello, TabsTrigger: pannello, TabsContent: pannello,
            },
        },
    });

    return w.text().replace(/\s+/g, ' ');
}

describe('RegolazioneImmediataGuide — i testi dicono quello che il programma fa', () => {
    test('lo storno si fa una volta sola, e senza un esercizio aperto non si fa: non è «sempre ammesso»', () => {
        const testo = testoDiTutteLeSchede();

        expect(testo).toContain('Lo storno si fa una volta sola. Se l\'esercizio della registrazione è chiuso, lo storno va nell\'esercizio aperto, con la provenienza indicata in causale; senza un esercizio aperto non si fa.');
        expect(testo).not.toContain('sempre ammesso');
    });

    test('dei casi in cui serve la fattura il programma ne ferma uno, il fornitore con la ritenuta; gli altri due li riconosci tu', () => {
        const testo = testoDiTutteLeSchede();

        expect(testo).toContain('I casi in cui serve la fattura');
        expect(testo).toContain('Il programma ti ferma in un caso solo: un fornitore soggetto a ritenuta. Gli altri due (un debito da pagare più avanti, un documento fiscale vero) li riconosci tu.');
        expect(testo).not.toContain('te lo dirà');
        expect(testo).not.toContain('Il sistema rifiuta la registrazione');
    });

    test('la spesa entra nel consuntivo e nel riparto della voce, senza l\'avviso di sforo e senza l\'addebito a una sola unità', () => {
        expect(testoDiTutteLeSchede()).toContain('DARE sulla voce, AVERE sulla cassa. La spesa entra nel consuntivo della voce e nel riparto della sua gestione. A differenza della fattura: niente avviso di sforo, e non si addebita a una sola unità.');
    });

    test('il fornitore resta scritto sulla registrazione e il registro lo nomina: non è «solo un\'etichetta»', () => {
        const testo = testoDiTutteLeSchede();

        expect(testo).toContain('resta scritto sulla registrazione e il registro di contabilità lo nomina, anche se poi cambi i suoi rappresentanti');
        expect(testo).not.toContain('solo un\'etichetta');
    });
});
