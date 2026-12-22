// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le funzioni pure della finestra «Ho fatto il bonifico» (`lib/portale/bonifico.ts`): la somma in centesimi interi, la causale riscritta con la regola
 * del server, la scelta di apertura e i gruppi. Il caso di Mario Rossi: rata 1 (€ 120,00) e R3 (€ 80,00) di serie, F2 (€ 250,00) da aggiungere.
 */

import { describe, expect, test } from 'vitest';
import casi from './causale.casi.json';
import {
    bonificoDellaRata,
    causaleDelleScelte,
    gruppiDelBonifico,
    importoDaCopiare,
    indirizzoSenzaBonifico,
    pagaIlCredito,
    rateScelte,
    sceltaIniziale,
    sommaDaVersare,
    testoDellaCausale,
    testoDellaCopia,
    unisciAllItaliana,
} from './bonifico';
import { RATA_1, RATA_F2, RATA_R3, bonificoConMolteRate, bonificoDeiLavoriAParte, bonificoDiRossi, rataDelBonifico } from './bonificoDiProva';

describe('la somma di quanto va versato', () => {
    const { rate } = bonificoDiRossi();

    test('Rossi: le rate di serie fanno € 200,00; con la F2 aggiunta € 450,00; con la sola R3 € 80,00', () => {
        expect(sommaDaVersare(rate, [1001, 1002])).toBe(20000);
        expect(sommaDaVersare(rate, new Set([1001, 1002, 1003]))).toBe(45000);
        expect(sommaDaVersare(rate, [1002])).toBe(8000);
        expect(sommaDaVersare(rate, [])).toBe(0);
    });

    test('somma i `da_versare`, non i residui: con € 50,00 di credito sulla rata 1 la cifra è € 150,00', () => {
        const conCredito = [{ ...RATA_1, dal_credito_ora: 5000, da_versare: 7000 }, RATA_R3];

        expect(sommaDaVersare(conCredito, [1001, 1002])).toBe(15000);
    });

    test('centesimi interi: tre rate da € 0,10 fanno 30 e non 0,30000000000000004', () => {
        const tre = [1, 2, 3].map((i) => rataDelBonifico({ chiave: i, da_versare: 10 }));

        expect(sommaDaVersare(tre, [1, 2, 3])).toBe(30);
        expect(Number.isInteger(sommaDaVersare(tre, [1, 2, 3]))).toBe(true);
    });

    test('una chiave che non è fra le rate non somma niente', () => {
        expect(sommaDaVersare(rate, [999])).toBe(0);
    });

    test('le rate scelte restano nell\'ordine delle rate, non in quello dei clic', () => {
        expect(rateScelte(rate, [1003, 1001]).map((r) => r.chiave)).toEqual([1001, 1003]);
    });
});

describe('la causale riscritta quando la scelta cambia', () => {
    const b = bonificoDiRossi();

    test('di serie è quella del server: «Mario Rossi, int. 8 e 12, rate 1 e R3»', () => {
        expect(causaleDelleScelte(b.causale, b.rate, [1001, 1002])).toBe('Mario Rossi, int. 8 e 12, rate 1 e R3');
        expect(causaleDelleScelte(b.causale, b.rate, [1001, 1002])).toBe(b.causale.testo);
    });

    test('con la F2 aggiunta: «rate 1, R3 e F2», e gli interni restano quelli delle rate scelte', () => {
        expect(causaleDelleScelte(b.causale, b.rate, [1001, 1002, 1003])).toBe('Mario Rossi, int. 8 e 12, rate 1, R3 e F2');
    });

    test('con la sola R3 il box 12 non c\'è più: «Mario Rossi, int. 8, rata R3»', () => {
        expect(causaleDelleScelte(b.causale, b.rate, [1002])).toBe('Mario Rossi, int. 8, rata R3');
    });

    test('senza rate scelte non c\'è causale', () => {
        expect(causaleDelleScelte(b.causale, b.rate, [])).toBeNull();
    });

    test('la rata 0 si scrive con la sua frase', () => {
        const zero = rataDelBonifico({ chiave: 5, sigla: 'situazione a inizio gestione', interni: ['8'] });

        expect(causaleDelleScelte({ nome: 'Anna Bianchi', interni: ['8'], sigle_di_serie: [], testo: null }, [zero], [5])).toBe('Anna Bianchi, int. 8, rata situazione a inizio gestione');
    });

    test('con tante rate scelte la causale resta di 140 lettere al massimo, con «e altre N»', () => {
        const molte = bonificoConMolteRate(25);
        molte.rate.forEach((r, i) => (r.sigla = `ACC${i + 1}`));
        const tutte = molte.rate.map((r) => r.chiave as number);
        const frase = causaleDelleScelte(molte.causale, molte.rate, tutte)!;

        expect(Array.from(frase).length).toBeLessThanOrEqual(140);
        expect(frase).toMatch(/^Mario Rossi, int. 8, rate ACC1, ACC2, ACC3, /);
        expect(frase).toMatch(/ e altre \d+$/);
    });

    test('unisce all\'italiana', () => {
        expect(unisciAllItaliana([])).toBe('');
        expect(unisciAllItaliana(['8'])).toBe('8');
        expect(unisciAllItaliana(['8', '12'])).toBe('8 e 12');
        expect(unisciAllItaliana(['8', '12', '14'])).toBe('8, 12 e 14');
    });
});

describe('la frase della pagina è quella del server, caso per caso (`causale.casi.json`, la stessa prova di Pest)', () => {
    test.each(casi.map((c) => [c.caso, c] as const))('%s', (_nome, c) => {
        expect(testoDellaCausale(c.nome, c.interni, c.sigle)).toBe(c.atteso);
    });

    test('il caso della causale di serie è nei casi', () => {
        expect(casi.find((c) => c.caso === 'serie')?.atteso).toBe(bonificoDiRossi().causale.testo);
    });
});

describe('le rate spuntate all\'apertura e i gruppi', () => {
    const b = bonificoDiRossi();

    test('dalla cifra: quelle di serie; da una rata: quella sola; da una rata che non c\'è: quelle di serie', () => {
        expect(sceltaIniziale(b)).toEqual([1001, 1002]);
        expect(sceltaIniziale(b, 1003)).toEqual([1003]);
        expect(sceltaIniziale(b, 999)).toEqual([1001, 1002]);
    });

    test('una rata in verifica, coperta o senza promemoria non si può spuntare né è di serie', () => {
        const con = bonificoDiRossi({
            rate: [
                RATA_1,
                rataDelBonifico({ ...RATA_R3, segnalabile: false, di_serie: false, segnalazione: 'in_verifica' }),
                rataDelBonifico({ ...RATA_F2, chiave: null, segnalabile: false }),
            ],
        });

        expect(sceltaIniziale(con)).toEqual([1001]);
        expect(sceltaIniziale(con, 1002)).toEqual([1001]);
        expect(gruppiDelBonifico(con).giorni.flatMap((g) => g.rate)).toHaveLength(1);
        expect(gruppiDelBonifico(con).da_aggiungere).toHaveLength(0);
    });

    test('i gruppi: «Entro il 31/01» con la 1 e la R3, «Puoi aggiungere» con la F2', () => {
        const g = gruppiDelBonifico(b);

        expect(g.scadute).toEqual([]);
        expect(g.giorni.map((x) => [x.giorno, x.rate.map((r) => r.nome)])).toEqual([['2027-01-31', ['Rata 1', 'Rata R3']]]);
        expect(g.da_aggiungere.map((r) => r.nome)).toEqual(['Rata F2']);
    });

    test('le scadute vengono prima, in un gruppo loro', () => {
        const scaduta = rataDelBonifico({ chiave: 7, nome: 'Rata 0', sigla: '0', scadenza: '2026-12-05', scaduta: true, giorni_ritardo: 46 });
        const g = gruppiDelBonifico(bonificoDiRossi({ rate: [scaduta, RATA_1] }));

        expect(g.scadute.map((r) => r.nome)).toEqual(['Rata 0']);
        expect(g.giorni.map((x) => x.giorno)).toEqual(['2027-01-31']);
    });

    test('il bonifico di una rata: nel palazzo o nella gestione a parte; nessuno se non si può segnalare', () => {
        const palazzo = bonificoDiRossi({ rate: [RATA_1, RATA_R3] });
        const aParte = bonificoDeiLavoriAParte();

        expect(bonificoDellaRata([palazzo, aParte], 1001)?.chiave).toBe('palazzo');
        expect(bonificoDellaRata([palazzo, aParte], 1003)?.chiave).toBe('gestione-12');
        expect(bonificoDellaRata([palazzo, aParte], 999)).toBeNull();
    });
});

describe('l\'importo da copiare', () => {
    test.each([
        [20000, '200,00'],
        [5, '0,05'],
        [450, '4,50'],
        [123456, '1234,56'],
        [0, '0,00'],
    ])('%i centesimi → %s', (centesimi, atteso) => {
        expect(importoDaCopiare(centesimi)).toBe(atteso);
    });
});

describe('il credito che paga tutte le rate scelte (decisione 1614, rilievo U1)', () => {
    const dalCredito = rataDelBonifico({ ...RATA_1, dal_credito_ora: 12000, da_versare: 0 });
    const rate = [dalCredito, { ...RATA_F2 }];

    test('la rata 1 tutta dal credito: sì; con la F2, che il credito non paga, no', () => {
        expect(pagaIlCredito(rate, [1001])).toBe(true);
        expect(pagaIlCredito(rate, [1001, 1003])).toBe(false);
    });

    test('niente scelto non è «paga il credito»; e nemmeno una rata a zero senza credito', () => {
        expect(pagaIlCredito(rate, [])).toBe(false);
        expect(pagaIlCredito([rataDelBonifico({ ...RATA_1, dal_credito_ora: 0, da_versare: 0 })], [1001])).toBe(false);
    });
});

describe('l\'indirizzo senza `bonifico` (rilievo U2)', () => {
    test.each([
        ['/user/posizione?condominio=6&bonifico=palazzo', '/user/posizione?condominio=6'],
        ['https://studio.example.it/user/posizione?bonifico=1003&condominio=6#rate', '/user/posizione?condominio=6#rate'],
        ['/user/posizione?bonifico=gestione-12', '/user/posizione'],
    ])('%s → %s', (prima, dopo) => {
        expect(indirizzoSenzaBonifico(prima)).toBe(dopo);
    });

    test('senza `bonifico` non c\'è niente da cambiare', () => {
        expect(indirizzoSenzaBonifico('/user/posizione?condominio=6')).toBeNull();
    });
});

describe('il testo dopo una «Copia» dice che cosa è stato copiato (rilievo U7)', () => {
    test.each([
        ['iban', true, 'portale.come_pagare.copiato'],
        ['iban', false, 'portale.come_pagare.non_copiato'],
        ['importo', true, 'portale.bonifico.importo_copiato'],
        ['importo', false, 'portale.bonifico.importo_non_copiato'],
        ['causale', true, 'portale.bonifico.causale_copiata'],
        ['causale', false, 'portale.bonifico.causale_non_copiata'],
        // Il beneficiario del bollettino di «Da pagare adesso» (decisione 1630).
        ['beneficiario', true, 'portale.bonifico.beneficiario_copiato'],
        ['beneficiario', false, 'portale.bonifico.beneficiario_non_copiato'],
    ] as const)('%s, riuscita %s → %s', (campo, riuscita, chiave) => {
        expect(testoDellaCopia(campo, riuscita)).toBe(chiave);
    });
});
