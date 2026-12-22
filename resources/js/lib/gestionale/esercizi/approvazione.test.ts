// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi delle scelte di «Approva il …», scritte con i nomi e le cifre veri; la seconda cifra di «Due importi»; la pila dei cassetti e il suo «Torna a …».
 */
import { describe, expect, test } from 'vitest';
import { chiaveDellInquilino, daScegliere, dueImporti, scelteIniziali, eDellaPagina, eUnImporto, fraseDelleRate, fraseDelleRegistrazioni, quanteRegistrazioni, registrazioniDopoLAssemblea, haLaScelta, paroleDellInquilino, proprietariDi, rigaDelleRate, scelteDaMandare, tornaA, type Cassetto, type Carta, type Scelte } from './approvazione';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const VERDI = { nome: 'Giuseppe Verdi', parte: 9000, a_chi: ['Paola Galli'], proprietari: 'Paola Galli' };

describe('le frasi delle scelte dell\'inquilino', () => {
    test('«Rimborsa», «Al condominio», «Non rimborsa» e «Due importi» dicono chi paga a chi, con la cifra', () => {
        const p = paroleDellInquilino(VERDI, '2026', euro);

        expect(p.proprietario_rimborsa).toEqual({ cosa: 'Il condominio chiede € 90,00 a Paola Galli. Giuseppe Verdi glieli rimborsa, fuori dal condominio.', nota: 'Il foglio di Paola Galli e il prospetto degli oneri accessori lo scrivono.' });
        expect(p.inquilino).toEqual({ cosa: 'Il condominio chiede € 90,00 a Giuseppe Verdi, con un saldo suo nel 2026.', nota: 'Paola Galli non c\'entra.' });
        expect(p.fra_loro.cosa).toBe('Il condominio chiede € 90,00 a Paola Galli, e Giuseppe Verdi non glieli rimborsa.');
        expect(p.due_importi.nota).toBe('Scrivi la parte di Giuseppe Verdi: quella di Paola Galli si calcola.');
    });

    test('una parte a credito non si chiede a nessuno: le frasi dicono il credito, senza segno meno davanti e senza «rimborsare»', () => {
        const euroConMeno = (c: number) => `${c < 0 ? '− ' : ''}€ ${(Math.abs(c) / 100).toFixed(2).replace('.', ',')}`;
        const p = paroleDellInquilino({ ...VERDI, parte: -7800 }, '2026', euroConMeno);

        expect(p.proprietario_rimborsa.cosa).toBe('Il credito di € 78,00 è compreso nel saldo di Paola Galli, ma spetta a Giuseppe Verdi.');
        expect(p.inquilino.cosa).toBe('Il credito di € 78,00 va nel saldo di Giuseppe Verdi, che ha un saldo suo nel 2026.');
        expect(p.fra_loro.cosa).toBe('Il credito di € 78,00 è compreso nel saldo di Paola Galli, regolato fra voi.');
        for (const x of Object.values(p)) expect(`${x.cosa} ${x.nota}`).not.toMatch(/chiede|rimborsa −|− €/);
    });

    test('senza il campo dei proprietari si usano quelli di `a_chi`, uniti con « e »', () => {
        expect(proprietariDi({ a_chi: ['Paola Galli', 'Luca Neri'] })).toBe('Paola Galli e Luca Neri');
        expect(paroleDellInquilino({ nome: 'Giuseppe Verdi', parte: 9000, a_chi: ['Paola Galli', 'Luca Neri'] }, '2026', euro).fra_loro.nota).toBe('Il foglio di Paola Galli e Luca Neri dice «regolati fra voi».');
    });
});

describe('«Due importi»: la seconda cifra si calcola', () => {
    test('90,00 − 50,00 = 40,00', () => {
        expect(dueImporti(9000, '50,00')).toEqual({ inquilino: 5000, proprietario: 4000 });
    });

    test('con il punto delle migliaia e con la cifra tonda', () => {
        expect(dueImporti(300000, '1.250,50')).toEqual({ inquilino: 125050, proprietario: 174950 });
        expect(dueImporti(9000, '90,00')).toEqual({ inquilino: 9000, proprietario: 0 });
        expect(dueImporti(9000, '0,00')).toEqual({ inquilino: 0, proprietario: 9000 });
    });

    test('senza cifra, o con più della sua parte, non si calcola', () => {
        expect(dueImporti(9000, '')).toBeNull();
        expect(dueImporti(9000, '   ')).toBeNull();
        expect(dueImporti(9000, '90,01')).toBeNull();
    });

    test('su un credito vale anche scritto senza il meno: − 73,52 − (− 20,00) = − 53,52 (Coda 1220)', () => {
        const atteso = { inquilino: -2000, proprietario: -5352 };
        expect(dueImporti(-7352, '20,00')).toEqual(atteso);
        expect(dueImporti(-7352, '20.00')).toEqual(atteso);
        expect(dueImporti(-7352, '-20,00')).toEqual(atteso);
        expect(dueImporti(-7352, '73,52')).toEqual({ inquilino: -7352, proprietario: 0 });
        expect(dueImporti(-7352, '0,00')).toEqual({ inquilino: 0, proprietario: -7352 });
        expect(dueImporti(-7352, '73,53')).toBeNull();
    });
});

describe('le rate mai emesse', () => {
    test('una rata, più rate, e senza ripetere il numero di piani diversi', () => {
        expect(fraseDelleRate([{ numero: 2 }], '2025')).toBe('La rata 2 del 2025');
        expect(fraseDelleRate([{ numero: 3 }, { numero: 2 }], '2025')).toBe('Le rate 2 e 3 del 2025');
        expect(fraseDelleRate([{ numero: 2 }, { numero: 2 }, { numero: 4 }, { numero: 3 }], '2025')).toBe('Le rate 2, 3 e 4 del 2025');
    });

    test('la riga del mini prospetto toglie l\'articolo', () => {
        expect(rigaDelleRate('La rata 4 del 2025')).toBe('Rata 4 del 2025');
        expect(rigaDelleRate('Le rate 3 e 4 del 2025')).toBe('Rate 3 e 4 del 2025');
    });
});

describe('la pila dei cassetti', () => {
    test('«Chi sono» e «Il verbale» li sa la pagina; gli altri li chiede al server', () => {
        expect(eDellaPagina('chi')).toBe(true);
        expect(eDellaPagina('verbale')).toBe(true);
        expect(eDellaPagina('estratto:3')).toBe(false);
    });

    test('«‹ Torna a …» dice il cassetto sotto: l\'elenco, le fatture di una voce, i controlli', () => {
        const voce: Cassetto = { tipo: 'fatture_voce', titolo: 'Luce: le fatture del 2024 e del 2025', sotto: '', href: '/f', anni: [], fatture: [] };

        expect(tornaA(undefined, null)).toBeNull();
        expect(tornaA({ chiave: 'chi', titolo: 'Chi sono' }, null)).toBe('Torna all\'elenco');
        expect(tornaA({ chiave: 'fatture_voce:7', titolo: 'Le fatture di Luce' }, voce)).toBe('Torna alle fatture di Luce');
        expect(tornaA({ chiave: 'fatture_da_pagare', titolo: 'x' }, { tipo: 'fatture_da_pagare', titolo: 'x', sotto: '', href: '/f', fatture: [] })).toBe('Torna alle fatture da pagare');
        expect(tornaA({ chiave: 'scrittura:1', titolo: 'La registrazione' }, null)).toBe('Torna a «La registrazione»');
        expect(tornaA({ chiave: 'registrazioni', titolo: 'Le registrazioni dopo l\'approvazione' }, null)).toBe('Torna alle registrazioni');
    });
});

describe('«Due importi» già salvato su un credito (Coda 1220)', () => {
    test('il campo parte da «20,00», senza il meno che non si può scrivere', () => {
        const carta = { chiave: 'inquilino', gestione_id: 1, immobile_id: 3, anagrafica_id: 8, parte: -7352, scelta: 'due_importi', importo_inquilino: -2000, nota: null } as unknown as Carta;

        expect(scelteIniziali({}, [carta]).inquilini['1|3|8'].importo).toBe('20,00');
    });
});

describe('«Due importi»: un campo vuoto o che non è un importo non vale «€ 0,00»', () => {
    const carta = { chiave: 'inquilino', da_scegliere: true, gestione_id: 1, immobile_id: 3, anagrafica_id: 8, nome: 'Giuseppe Verdi', unita: 'Int. 3', parte: 9000, a_chi: ['Paola Galli'],
        scelta: null, importo_inquilino: null, nota: null, scelte: {}, frase: 'x' } as unknown as Carta;
    const scelte = (importo: string): Scelte => ({ riparto: null, rate_non_pagate: null, rate_mai_emesse: null, gestioni: {}, accordi: {}, saldi: {},
        inquilini: { [chiaveDellInquilino(carta as never)]: { scelta: 'due_importi', importo, nota: '' } } });

    test('la richiesta manda `null` per il campo vuoto e per «abc»; per «50,00» e «0,00» manda il testo', () => {
        const manda = (importo: string) => (scelteDaMandare([carta], scelte(importo)).inquilini as Array<{ importo_inquilino: string | null }>)[0].importo_inquilino;

        expect(manda('')).toBeNull();
        expect(manda('   ')).toBeNull();
        expect(manda('abc')).toBeNull();
        expect(manda('50,00')).toBe('50,00');
        expect(manda('0,00')).toBe('0,00');
    });

    test('la carta ha la sua scelta solo con un importo vero', () => {
        expect(haLaScelta(carta, scelte(''))).toBe(false);
        expect(haLaScelta(carta, scelte('abc'))).toBe(false);
        expect(haLaScelta({ ...carta, parte: 300000 } as Carta, scelte('1.250,50'))).toBe(true);
        // Più della sua parte non è una scelta: come in «Conguaglio», che lo rifiuta (Coda 1220).
        expect(haLaScelta(carta, scelte('90,00'))).toBe(true);
        expect(haLaScelta(carta, scelte('90,01'))).toBe(false);
        expect(haLaScelta({ ...carta, parte: -7352 } as Carta, scelte('20,00'))).toBe(true);
        expect(haLaScelta({ ...carta, parte: -7352 } as Carta, scelte('73,53'))).toBe(false);
        expect(eUnImporto('12,5')).toBe(true);
        expect(eUnImporto('1,2,3')).toBe(false);
    });
});

describe('Le registrazioni dopo l\'approvazione, in parole', () => {
    const q = (nuova: number, cambiata: number, tolta: number) => ({ nuova, cambiata, tolta });

    test('la riga sotto il titolo: una sola, un tipo solo, o più tipi', () => {
        expect(registrazioniDopoLAssemblea(q(1, 0, 0), '10/02/2026')).toBe('1 registrazione nuova dopo l\'assemblea del 10/02/2026.');
        expect(registrazioniDopoLAssemblea(q(0, 1, 0), '10/02/2026')).toBe('1 registrazione cambiata dopo l\'assemblea del 10/02/2026.');
        expect(registrazioniDopoLAssemblea(q(0, 0, 2), '10/02/2026')).toBe('2 registrazioni tolte dopo l\'assemblea del 10/02/2026.');
        expect(registrazioniDopoLAssemblea(q(3, 3, 1), '10/02/2026')).toBe('7 registrazioni dopo l\'assemblea del 10/02/2026: 3 nuove, 3 cambiate e 1 tolta.');
        expect(registrazioniDopoLAssemblea(q(1, 0, 1), '10/02/2026')).toBe('2 registrazioni dopo l\'assemblea del 10/02/2026: 1 nuova e 1 tolta.');
        expect(registrazioniDopoLAssemblea(q(0, 0, 0), '10/02/2026')).toBe('');
    });

    test('la tessera: come la frase del giornale, con il sostantivo sul primo', () => {
        expect(fraseDelleRegistrazioni(q(1, 0, 0))).toBe('1 registrazione nuova');
        expect(fraseDelleRegistrazioni(q(2, 1, 1))).toBe('2 registrazioni nuove, 1 cambiata e 1 tolta');
        expect(fraseDelleRegistrazioni(q(0, 1, 0))).toBe('1 registrazione cambiata');
        expect(fraseDelleRegistrazioni(q(0, 0, 0))).toBe('');
    });

    test('quante: dal server se le manda, altrimenti dalle righe', () => {
        const righe = [{ scrittura_id: 1, cosa: 'nuova', data: null, protocollo: null, causale: null }, { scrittura_id: 2, cosa: 'tolta', data: null, protocollo: null, causale: null }];
        expect(quanteRegistrazioni(righe)).toEqual(q(1, 0, 1));
        expect(quanteRegistrazioni(righe, q(40, 10, 5))).toEqual(q(40, 10, 5));
    });
});

describe('gli acconti dove non ci sono quote (Coda 1078)', () => {
    const riga = (anagrafica_id: number, scelta: 'conguaglio' | 'acconto' | null = null) => ({ gestione_id: 7, anagrafica_id, nome: 'x', gestione: 'Facciata', importo: 1000, senza_quote: true, nel_rendiconto: false, scelta, frase: 'x' });
    const carta = (persone: ReturnType<typeof riga>[]): Carta => ({ chiave: 'acconti', da_scegliere: true, frase: 'x', nel_conguaglio: 'x', resta_un_acconto: 'x', ordinaria: { id: 1, nome: 'Ord' }, persone });

    test('le scelte iniziali vengono dalle righe della carta e dalla lista che il server rimanda (le rifatte)', () => {
        const s = scelteIniziali({ acconti: [{ gestione_id: 7, anagrafica_id: 21, scelta: 'acconto' }] }, [carta([riga(21), riga(22, 'conguaglio')])]);

        expect(s.acconti).toEqual({ '7|21': 'acconto', '7|22': 'conguaglio' });
    });

    test('la carta ha la sua scelta solo quando ogni riga ce l\'ha; i «da scegliere» si contano', () => {
        const carte = [carta([riga(21), riga(22)])];
        const s = scelteIniziali({}, carte);

        expect(haLaScelta(carte[0], s)).toBe(false);
        expect(daScegliere(carte, s)).toBe(1);
        s.acconti['7|21'] = 'conguaglio';
        expect(haLaScelta(carte[0], s)).toBe(false);
        s.acconti['7|22'] = 'acconto';
        expect(haLaScelta(carte[0], s)).toBe(true);
        expect(daScegliere(carte, s)).toBe(0);
    });

    test('il clic manda la lista delle scelte fatte, nella forma che la whitelist del server rilegge, e niente se non ce n\'è nessuna', () => {
        const carte = [carta([riga(21), riga(22)])];
        const s = scelteIniziali({}, carte);

        expect(scelteDaMandare(carte, s).acconti).toBeUndefined();
        s.acconti['7|22'] = 'acconto';
        expect(scelteDaMandare(carte, s).acconti).toEqual([{ gestione_id: 7, anagrafica_id: 22, scelta: 'acconto' }]);
    });
});
