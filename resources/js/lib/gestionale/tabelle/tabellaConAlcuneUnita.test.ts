// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Una tabella con alcune unità» (Coda 1016): le regole della finestra e di «Riporta a 1000». I valori e le cifre in euro si provano sugli **stessi casi**
 * della prova PHP (`tests/Fixtures/tabella_con_alcune_unita_casi.json`, `TabellaConAlcuneUnitaTest`): il server calcola, la pagina mostra la stessa regola.
 * Il caso: Via Roma 12, il tetto dei box A e C, € 300,00; Box A 12.50 millesimi e Box C 17.50.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import {
    aInteri, azzeratiDalRiporto, centesimiDaTesto, decimaliDellaTabellaNuova, fraseRiportaAZero, elenco, euro, fraseSenzaMillesimi, gruppiDelleUnita, inTesto, nomeLibero, nomeProposto, percentuali, puoRiportare, riportaA1000,
    ripartisciInCentesimi, scorciatoie, sommaInTesto, valoriDelleUnita, type TabellaDellaFinestra, type UnitaDellaFinestra,
} from './tabellaConAlcuneUnita';

interface CasoValori {
    che_cosa: string; decimali: number; modo: 'millesimi' | 'uguali'; riporta: boolean; partenza: Record<string, string>; unita: number[];
    valori: Record<string, string>; senza_valore: number[]; importo_centesimi: number; euro: number[];
}
interface CasoAZero { che_cosa: string; decimali: number; partenza: Record<string, string>; unita: number[]; azzerate: number[] }
interface CasoDueTitolari { che_cosa: string; unita: number[]; titolari: Record<string, number>; importo_centesimi: number; anteprima: number[]; motore_per_unita: number[] }
interface CasoRiporta { che_cosa: string; decimali: number; valori: string[]; atteso: string[]; puo: boolean }

const casi = JSON.parse(readFileSync(resolve(process.cwd(), 'tests/Fixtures/tabella_con_alcune_unita_casi.json'), 'utf8')) as { valori: CasoValori[]; riporta: CasoRiporta[]; riporta_a_zero: CasoAZero[]; due_titolari: CasoDueTitolari[] };

describe('i casi condivisi con il server', () => {
    test('la fixture ha i casi', () => {
        expect(casi.valori.length).toBeGreaterThan(8);
        expect(casi.riporta.length).toBeGreaterThan(3);
    });

    test.each(casi.valori.map((c) => [c.che_cosa, c] as const))('valori e cifre in euro: %s', (_nome, c) => {
        const partenza: TabellaDellaFinestra = { id: 1, nome: 'Proprietà', decimali: c.decimali, valori: c.partenza };
        const r = valoriDelleUnita(c.unita, c.modo, c.riporta, partenza);
        expect(Object.fromEntries(Object.entries(r.valori).map(([k, v]) => [k, v]))).toEqual(c.valori);
        expect(r.senzaValore).toEqual(c.senza_valore);
        // Le cifre in euro, come le calcola il motore con un titolare solo per unità: i resti maggiori.
        const pagano = ripartisciInCentesimi(c.importo_centesimi, c.unita.map((id) => r.valori[id]));
        expect(pagano).toEqual(c.euro);
        expect(pagano.reduce((s, x) => s + x, 0)).toBe(c.importo_centesimi);
    });

    test.each(casi.riporta.map((c) => [c.che_cosa, c] as const))('«Riporta a 1000»: %s', (_nome, c) => {
        expect(riportaA1000(c.valori, c.decimali)).toEqual(c.atteso);
        expect(puoRiportare(c.valori).si).toBe(c.puo);
    });
});

describe('«Riporta a 1000» e i decimali della tabella nuova (Coda 1016, scettico 2b M3)', () => {
    test.each(casi.riporta_a_zero.map((c) => [c.che_cosa, c] as const))('le unità che vanno a zero, come le dice il server: %s', (_nome, c) => {
        const partenza: TabellaDellaFinestra = { id: 1, nome: 'Proprietà', decimali: c.decimali, valori: c.partenza };
        expect(valoriDelleUnita(c.unita, 'millesimi', true, partenza).azzerate).toEqual(c.azzerate);
        // Senza «Riporta a 1000» nessun valore viene toccato.
        expect(valoriDelleUnita(c.unita, 'millesimi', false, partenza).azzerate).toEqual([]);
    });

    test('con «Riporta a 1000» la tabella nuova ha almeno due decimali, anche in parti uguali; senza resta com\'è', () => {
        const senzaDecimali: TabellaDellaFinestra = { id: 1, nome: 'T', decimali: 0, valori: { '11': '12', '12': '17' } };
        expect(decimaliDellaTabellaNuova(senzaDecimali, true)).toBe(2);
        expect(decimaliDellaTabellaNuova(senzaDecimali, false)).toBe(0);
        expect(decimaliDellaTabellaNuova({ ...senzaDecimali, decimali: 3 }, true)).toBe(3);
        expect(decimaliDellaTabellaNuova(null, true)).toBe(2);
        expect(valoriDelleUnita([11, 12], 'uguali', true, senzaDecimali).valori).toEqual({ 11: '500.00', 12: '500.00' });
        expect(valoriDelleUnita([11, 12], 'millesimi', false, senzaDecimali).valori).toEqual({ 11: '12', 12: '17' });
    });

    test('nella griglia, con i decimali della tabella: 5997, 4000 e 3 senza decimali portano la cantina a zero, e lo si vede dai valori', () => {
        const dopo = riportaA1000(['5997', '4000', '3'], 0);
        expect(dopo).toEqual(['600', '400', '0']);
        expect(azzeratiDalRiporto(['5997', '4000', '3'], dopo)).toEqual([2]);
        // Le caselle vuote o a zero di partenza non contano.
        expect(azzeratiDalRiporto(['10', '', '0'], riportaA1000(['10', '', '0'], 0))).toEqual([]);
    });

    test('la frase è quella del server, al singolare e al plurale', () => {
        expect(fraseRiportaAZero(['Cantina 3'])).toBe('Con «Riporta a 1000» Cantina 3 andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.');
        expect(fraseRiportaAZero(['Cantina 3', 'Box 2'])).toBe('Con «Riporta a 1000» Cantina 3 e Box 2 andrebbero a 0 e non pagherebbero niente: togli «Riporta a 1000» o toglile dalla scelta.');
    });
});

describe('l\'anteprima e il motore con due titolari (Coda 1016, scettico 2b B1)', () => {
    test.each(casi.due_titolari.map((c) => [c.che_cosa, c] as const))('l\'anteprima divide per unità, il motore anche per titolare: la differenza è di un centesimo: %s', (_nome, c) => {
        // L'anteprima non sa dei titolari: tre unità alla pari, il centesimo alla prima. Il motore, con due titolari nella seconda, lo dà alla seconda
        // (la prova del server, `TabellaConAlcuneUnitaTest`, lo legge dalle rate).
        const anteprima = ripartisciInCentesimi(c.importo_centesimi, c.unita.map(() => '1.00'));
        expect(anteprima).toEqual(c.anteprima);
        expect(anteprima.reduce((s, x) => s + x, 0)).toBe(c.importo_centesimi);
        expect(c.motore_per_unita.reduce((s, x) => s + x, 0)).toBe(c.importo_centesimi);
        const differenze = anteprima.map((x, i) => Math.abs(x - c.motore_per_unita[i]));
        expect(Math.max(...differenze)).toBe(1);
    });
});

describe('«Riporta a 1000»', () => {
    test('un terzo ciascuno: 333.34, 333.33, 333.33, e il totale fa 1000 esatti', () => {
        const r = riportaA1000(['1', '1', '1'], 2);
        expect(r).toEqual(['333.34', '333.33', '333.33']);
        expect(sommaInTesto(r, 2)).toBe('1000.00');
    });

    test('12.50 e 17.50 diventano 416.67 e 583.33: l\'ultimo millesimo va al resto più grande', () => {
        expect(riportaA1000(['12.50', '17.50'], 2)).toEqual(['416.67', '583.33']);
    });

    test('a pari resto il centesimo va al primo dell\'elenco', () => {
        expect(riportaA1000(['1', '1', '1'], 2)[0]).toBe('333.34');
        expect(riportaA1000(['1', '1', '1', '1', '1', '1'], 0)).toEqual(['167', '167', '167', '167', '166', '166']);
    });

    test('con i decimali della tabella: a tre decimali il totale fa 1000.000', () => {
        const r = riportaA1000(['1', '2', '4'], 3);
        expect(r).toEqual(['142.857', '285.714', '571.429']);
        expect(sommaInTesto(r, 3)).toBe('1000.000');
    });

    test('il totale zero non si può riportare: i valori restano com\'erano, il pulsante è spento e dice perché', () => {
        expect(riportaA1000(['0', '', '0.00'], 2)).toEqual(['0', '', '0.00']);
        const p = puoRiportare(['0', '', '0.00']);
        expect(p.si).toBe(false);
        expect(!p.si && p.perche).toContain('Il totale è zero');
    });

    test('il totale già 1000 non si riporta: il pulsante è spento e dice perché', () => {
        const p = puoRiportare(['500.00', '500.00']);
        expect(p.si).toBe(false);
        expect(!p.si && p.perche).toBe('Il totale è già 1000.');
        expect(puoRiportare(['500.00', '500.01']).si).toBe(true);
    });

    test('le caselle vuote o a zero restano come sono, le altre si riportano', () => {
        expect(riportaA1000(['', '0.00', '10'], 2)).toEqual(['', '0.00', '1000.00']);
    });

    test('i valori con la virgola si leggono', () => {
        expect(riportaA1000(['12,50', '17,5'], 2)).toEqual(['416.67', '583.33']);
    });
});

describe('i valori delle unità', () => {
    const proprieta: TabellaDellaFinestra = { id: 1, nome: 'Proprietà', decimali: 2, valori: { '11': '12.50', '12': '10.00', '13': '17.50', '14': '0.00' } };

    test('i loro millesimi: Box A 12.50 e Box C 17.50', () => {
        const r = valoriDelleUnita([11, 13], 'millesimi', false, proprieta);
        expect(r.valori).toEqual({ 11: '12.50', 13: '17.50' });
        expect(r.senzaValore).toEqual([]);
        expect(r.decimali).toBe(2);
    });

    test('in parti uguali: 1 a testa, e con «Riporta a 1000» 500.00 e 500.00', () => {
        expect(valoriDelleUnita([11, 13], 'uguali', false, proprieta).valori).toEqual({ 11: '1.00', 13: '1.00' });
        expect(valoriDelleUnita([11, 13], 'uguali', true, proprieta).valori).toEqual({ 11: '500.00', 13: '500.00' });
    });

    test('un\'unità assente o a zero nella tabella di partenza è «senza valore», e si dice', () => {
        const r = valoriDelleUnita([11, 14, 15], 'millesimi', false, proprieta);
        expect(r.senzaValore).toEqual([14, 15]);
        // In parti uguali non conta: nessuna tabella di partenza da guardare.
        expect(valoriDelleUnita([11, 14, 15], 'uguali', false, proprieta).senzaValore).toEqual([]);
    });

    test('la frase per le unità senza millesimi è quella del server, al singolare e al plurale', () => {
        expect(fraseSenzaMillesimi(['Box D'], 'Proprietà')).toBe('Box D non ha millesimi in «Proprietà»: toglila dalla scelta o scegli «In parti uguali».');
        expect(fraseSenzaMillesimi(['Box D', 'Interno 4'], 'Proprietà')).toBe('Box D e Interno 4 non hanno millesimi in «Proprietà»: toglile dalla scelta o scegli «In parti uguali».');
        expect(fraseSenzaMillesimi(['A', 'B', 'C'], 'P')).toBe('A, B e C non hanno millesimi in «P»: toglile dalla scelta o scegli «In parti uguali».');
    });

    test('i valori più precisi dei decimali della tabella si conservano', () => {
        const t: TabellaDellaFinestra = { id: 2, nome: 'T', decimali: 2, valori: { '1': '228.5002', '2': '771.4998' } };
        expect(valoriDelleUnita([1, 2], 'millesimi', false, t).valori).toEqual({ 1: '228.5002', 2: '771.4998' });
    });

    test('la lettura e la scrittura in unità di 10^-5', () => {
        expect(aInteri('12.50')).toBe(1250000);
        expect(aInteri('12,5')).toBe(1250000);
        expect(aInteri('')).toBe(0);
        expect(aInteri('abc')).toBe(0);
        expect(inTesto(1250000, 2)).toBe('12.50');
        expect(inTesto(100000, 0)).toBe('1');
        expect(inTesto(22850020, 2)).toBe('228.5002');
    });
});

describe('quanto paga ognuno', () => {
    test('il caso del tetto: € 125,00 e € 175,00 sui € 300,00, € 150,00 e € 150,00 in parti uguali', () => {
        expect(ripartisciInCentesimi(30000, ['12.50', '17.50'])).toEqual([12500, 17500]);
        expect(ripartisciInCentesimi(30000, ['1.00', '1.00'])).toEqual([15000, 15000]);
    });

    test('tre unità, € 100,00 in parti uguali: 33,34, 33,33 e 33,33 (lo stesso caso della prova del server)', () => {
        const r = ripartisciInCentesimi(10000, ['1.00', '1.00', '1.00']);
        expect(r).toEqual([3334, 3333, 3333]);
        expect(r.reduce((s, x) => s + x, 0)).toBe(10000);
    });

    test('senza nessun valore positivo si divide per teste, come il server', () => {
        expect(ripartisciInCentesimi(10000, ['0', '0'])).toEqual([5000, 5000]);
    });

    test('le quote in percentuale e gli euro scritti all\'italiana', () => {
        expect(percentuali(['12.50', '17.50'])).toEqual(['41,67 %', '58,33 %']);
        expect(euro(12500)).toBe('€ 125,00');
        expect(euro(125000)).toBe('€ 1.250,00');
        expect(euro(5)).toBe('€ 0,05');
    });

    test('l\'importo scritto nella voce («300,00», «1.250,00») si legge in centesimi, una volta sola', () => {
        expect(centesimiDaTesto('300,00')).toBe(30000);
        expect(centesimiDaTesto('1.250,00')).toBe(125000);
        expect(centesimiDaTesto('')).toBe(0);
        expect(centesimiDaTesto('0,00')).toBe(0);
    });
});

// ─── Le unità, i gruppi, il nome ─────────────────────────────────────────────────────────────────────────────────

const u = (id: number, nome: string, scala: [number, string] | null = null, palazzina: [number, string] | null = null): UnitaDellaFinestra =>
    ({ id, nome, scala: scala ? { id: scala[0], nome: scala[1] } : null, palazzina: palazzina ? { id: palazzina[0], nome: palazzina[1] } : null, proprietari: [] });

const CONDOMINIO = [
    u(1, 'Interno 1', [1, 'Scala A'], [1, 'Palazzina A']), u(2, 'Interno 2', [1, 'Scala A'], [1, 'Palazzina A']), u(3, 'Interno 3', [1, 'Scala A'], [1, 'Palazzina A']),
    u(4, 'Interno 4', [2, 'Scala B'], [1, 'Palazzina A']), u(5, 'Interno 5', [2, 'Scala B'], [1, 'Palazzina A']), u(6, 'Interno 6', [2, 'Scala B'], [1, 'Palazzina A']),
    u(7, 'Box A'), u(8, 'Box B'), u(9, 'Box C'), u(10, 'Box D'),
];
const per = (...ids: number[]) => CONDOMINIO.filter((x) => ids.includes(x.id));

describe('le scorciatoie e i gruppi', () => {
    test('«Tutte», «Palazzina …», «Scala …» e «Nessuna», ciascuna con le sue unità', () => {
        const s = scorciatoie(CONDOMINIO);
        expect(s.map((x) => x.etichetta)).toEqual(['Tutte', 'Palazzina A', 'Scala A', 'Scala B', 'Nessuna']);
        expect(s.find((x) => x.etichetta === 'Tutte')!.unita).toHaveLength(10);
        expect(s.find((x) => x.etichetta === 'Palazzina A')!.unita).toEqual([1, 2, 3, 4, 5, 6]);
        expect(s.find((x) => x.etichetta === 'Scala B')!.unita).toEqual([4, 5, 6]);
        expect(s.find((x) => x.etichetta === 'Nessuna')!.unita).toEqual([]);
    });

    test('le scorciatoie senza unità non si mostrano: senza palazzine né scale restano «Tutte» e «Nessuna»', () => {
        expect(scorciatoie(per(7, 8, 9, 10)).map((x) => x.etichetta)).toEqual(['Tutte', 'Nessuna']);
        expect(scorciatoie([])).toEqual([]);
    });

    test('due scale con lo stesso nome in due palazzine si distinguono', () => {
        const due = [u(1, 'A1', [1, 'Scala A'], [1, 'Palazzina 1']), u(2, 'B1', [2, 'Scala A'], [2, 'Palazzina 2'])];
        expect(scorciatoie(due).map((x) => x.etichetta)).toEqual(['Tutte', 'Palazzina 1', 'Palazzina 2', 'Scala A (palazzina 1)', 'Scala A (palazzina 2)', 'Nessuna']);
    });

    test('le unità si raggruppano per palazzina e scala; chi non ha scala è «Senza scala»', () => {
        const g = gruppiDelleUnita(CONDOMINIO);
        expect(g.map((x) => x.titolo)).toEqual(['Palazzina A · Scala A', 'Palazzina A · Scala B', 'Senza scala']);
        expect(g[2].unita.map((x) => x.nome)).toEqual(['Box A', 'Box B', 'Box C', 'Box D']);
    });
});

describe('il nome proposto dalle unità', () => {
    test('«Box A e C»', () => expect(nomeProposto(per(7, 9), CONDOMINIO)).toBe('Box A e C'));
    test('«Interno 1, 2 e 5»', () => expect(nomeProposto(per(1, 2, 5), CONDOMINIO)).toBe('Interno 1, 2 e 5'));
    test('una scala intera prende il suo nome: «Scala A»', () => expect(nomeProposto(per(1, 2, 3), CONDOMINIO)).toBe('Scala A'));
    test('una palazzina intera: «Palazzina A»', () => expect(nomeProposto(per(1, 2, 3, 4, 5, 6), CONDOMINIO)).toBe('Palazzina A'));
    test('tutte le unità', () => expect(nomeProposto(CONDOMINIO, CONDOMINIO)).toBe('Tutte le unità'));
    test('una sola unità: il suo nome', () => expect(nomeProposto(per(7), CONDOMINIO)).toBe('Box A'));
    test('un nome già usato da una tabella del condominio prende un numero: nel menu della voce due nomi uguali non si distinguono', () => {
        expect(nomeLibero('Scala 1', ['Proprietà'])).toBe('Scala 1');
        expect(nomeLibero('Scala 1', ['Proprietà', ' scala 1 '])).toBe('Scala 1 (2)');
        expect(nomeLibero('Scala 1', ['Scala 1', 'Scala 1 (2)'])).toBe('Scala 1 (3)');
        expect(nomeLibero('', [''])).toBe('');
    });
    test('nessuna unità: nessun nome', () => expect(nomeProposto([], CONDOMINIO)).toBe(''));

    test('unità con nomi che non hanno una parola in comune: si elencano', () => {
        expect(nomeProposto([u(1, 'Negozio'), u(2, 'Box A')], CONDOMINIO)).toBe('Negozio e Box A');
    });

    test('con tante unità il nome è breve', () => {
        const dodici = Array.from({ length: 12 }, (_, i) => u(100 + i, `Box ${i + 1}`));
        expect(nomeProposto(dodici.slice(0, 8), [...dodici, ...CONDOMINIO])).toBe('Box (8 unità)');
        const diverse = Array.from({ length: 8 }, (_, i) => u(200 + i, `${['Negozio', 'Studio', 'Ufficio', 'Bar', 'Cantina', 'Garage', 'Lavanderia', 'Sala'][i]}`));
        expect(nomeProposto(diverse, [...diverse, ...CONDOMINIO])).toBe('Tabella di 8 unità');
    });

    test('l\'elenco in italiano: «A», «A e B», «A, B e C»', () => {
        expect(elenco(['A'])).toBe('A');
        expect(elenco(['A', 'B'])).toBe('A e B');
        expect(elenco(['A', 'B', 'C'])).toBe('A, B e C');
    });
});
