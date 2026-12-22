// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le funzioni pure del bollettino di «Da pagare adesso» (1.13.0-beta.6, decisione 1630): `lib/portale/bollettino.ts`. Il caso: Tobia Cecchino, € 96,25
 * in 5 rate scadute dei suoi interni 1B e 1C, il 21/12/2026.
 */

import { describe, expect, test } from 'vitest';
import {
    RIGHE_NELLA_TABELLA,
    conPiuUnita,
    contoDellaTabella,
    creditoSulleRateFuori,
    giorniFra,
    gruppiPerUnita,
    interniDelleRate,
    pagataDalCredito,
    pagataInParteDalCredito,
    rateFuoriDallaCifra,
    restoDaVersare,
    scaduteDellaCifra,
    soloRateFuori,
    sommaDaVersare,
    sommaGiaSegnalata,
    vociDellaMatrice,
} from '@/lib/portale/bollettino';
import { RATE_DI_TOBIA, bonificoDiTobia, daPagareAdessoDiTobia, rataDaPagareAdesso, rataDelBonifico } from '@/lib/portale/bonificoDiProva';

describe('scaduteDellaCifra', () => {
    test('Tobia: 5 scadute su 5, dalla più vecchia, il 05/01/2026', () => {
        expect(scaduteDellaCifra(daPagareAdessoDiTobia().rate)).toEqual({ quante: 5, tutte: true, dal: '2026-01-05' });
    });

    test('una sola scaduta fra due: non tutte', () => {
        expect(scaduteDellaCifra([{ scaduta: false, scadenza: '2027-01-05' }, { scaduta: true, scadenza: '2026-11-18' }])).toEqual({ quante: 1, tutte: false, dal: '2026-11-18' });
    });

    test('nessuna scaduta, o nessuna rata: niente', () => {
        expect(scaduteDellaCifra([{ scaduta: false, scadenza: '2027-01-05' }])).toBeNull();
        expect(scaduteDellaCifra([])).toBeNull();
    });
});

describe('giorniFra', () => {
    test('dal 21/12/2026 al 05/01/2027 sono 15 giorni, anche a cavallo dell\'anno', () => {
        expect(giorniFra('2026-12-21', '2027-01-05')).toBe(15);
    });

    test('lo stesso giorno 0, domani 1; il passaggio all\'ora legale non sposta il conto', () => {
        expect(giorniFra('2026-12-21', '2026-12-21')).toBe(0);
        expect(giorniFra('2026-12-21', '2026-12-22')).toBe(1);
        expect(giorniFra('2027-03-27', '2027-03-29')).toBe(2);
    });

    test('con un giorno che manca, o storto, niente', () => {
        expect(giorniFra(null, '2027-01-05')).toBeNull();
        expect(giorniFra('2026-12-21', undefined)).toBeNull();
        expect(giorniFra('ieri', '2027-01-05')).toBeNull();
    });
});

describe('interniDelleRate', () => {
    test('gli interni delle rate scelte, nell\'ordine delle unità della persona', () => {
        expect(interniDelleRate(bonificoDiTobia(), () => true)).toEqual(['1B', '1C']);
        expect(interniDelleRate(bonificoDiTobia(), (r) => r.interni.includes('1C'))).toEqual(['1C']);
    });

    test('un interno che la causale non elenca va in fondo; senza bonifico niente', () => {
        const b = bonificoDiTobia();
        const conIlBox = { ...b, rate: [...b.rate, rataDelBonifico({ rata_id: 99, interni: ['box 3'] })] };

        expect(interniDelleRate(conIlBox, () => true)).toEqual(['1B', '1C', 'box 3']);
        expect(interniDelleRate(null, () => true)).toEqual([]);
    });
});

describe('gruppiPerUnita', () => {
    test('Tobia: due gruppi, nell\'ordine della prima rata di ognuno, con il totale dell\'interno', () => {
        const gruppi = gruppiPerUnita(daPagareAdessoDiTobia().rate);

        expect(gruppi.map((g) => [g.unita, g.rate.map((r) => r.id), g.totale])).toEqual([
            ['Scala A, interno 1C', ['rata-51', 'rata-52', 'rata-53'], 9590],
            ['Interno 1B', ['rata-54', 'rata-55'], 35],
        ]);
    });

    test('il totale conta anche le rate che la tabella non mostra', () => {
        const tutte = daPagareAdessoDiTobia().rate;
        const gruppi = gruppiPerUnita(tutte.slice(0, 4), tutte);

        expect(gruppi.map((g) => [g.unita, g.rate.length, g.totale])).toEqual([
            ['Scala A, interno 1C', 3, 9590],
            ['Interno 1B', 1, 35],
        ]);
    });

    test('una rata di più unità è un gruppo suo, con tutte le unità; una rata senza unità ha il gruppo `null`', () => {
        const due = rataDaPagareAdesso(rataDelBonifico({ rata_id: 1, residuo: 12000 }), { unita: 'Int. 8 e Box 12' });
        const senza = rataDaPagareAdesso(rataDelBonifico({ rata_id: 2, residuo: 500 }), { unita: null });

        expect(gruppiPerUnita([due, senza]).map((g) => [g.unita, g.totale])).toEqual([
            ['Int. 8 e Box 12', 12000],
            [null, 500],
        ]);
    });

    test('conPiuUnita: con una sola unità la riga del gruppo non serve', () => {
        expect(conPiuUnita(daPagareAdessoDiTobia().rate)).toBe(true);
        expect(conPiuUnita(daPagareAdessoDiTobia().rate.slice(0, 3))).toBe(false);
    });

    test('sei righe nella tabella (decisione 1630 (2))', () => {
        expect(RIGHE_NELLA_TABELLA).toBe(6);
    });
});

describe('contoDellaTabella', () => {
    test('la cifra uguale a «In tutto»: niente conto', () => {
        expect(contoDellaTabella(daPagareAdessoDiTobia())).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 0, fuori: 0, da_versare: null });
    });

    test('i dati di prima, senza la cifra: niente conto', () => {
        const prima = daPagareAdessoDiTobia();
        delete prima.cifra;

        expect(contoDellaTabella(prima).da_versare).toBeNull();
    });

    test('scena 4: € 96,25, meno € 30,00 di credito, fa € 66,25', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...r, dal_credito_ora: 3000, da_versare: 2000 }) : r));

        expect(contoDellaTabella(daPagareAdessoDiTobia({ cifra: 6625, dal_credito_ora: 3000 }, rate))).toEqual({ in_tutto: 9625, dal_credito: 3000, in_verifica: 0, fuori: 0, da_versare: 6625 });
    });

    test('scena 6: € 96,25, meno € 94,95 in verifica, fa € 1,30', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id <= 52 ? rataDelBonifico({ ...r, segnalazione: 'in_verifica', di_serie: false }) : r));

        expect(contoDellaTabella(daPagareAdessoDiTobia({ cifra: 130, numero_rate: 3 }, rate))).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 9495, fuori: 0, da_versare: 130 });
    });

    test('Coda 1219: € 50,00 della situazione a inizio gestione, € 30,00 già segnalati con un altro bonifico: € 96,25 meno € 30,00 in verifica fa € 66,25', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...r, gia_segnalato: 3000, da_versare: 2000 }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 6625, in_verifica: [{ importo: 3000, giorno: '2026-12-10', numero_rate: 1, credito: false, dal_credito: 0, rate: [] }] }, rate);

        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 3000, fuori: 0, da_versare: 6625 });
        expect(sommaGiaSegnalata(elenco.rate)).toBe(3000);
    });

    test('una rata coperta conta tutto il suo resto nel credito', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...r, coperta: true, di_serie: false }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 4625 }, rate);
        elenco.rate[0].coperta = true;

        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 5000, in_verifica: 0, fuori: 0, da_versare: 4625 });
    });

    test('se il conto non torna con la cifra del server resta solo «Da versare»', () => {
        expect(contoDellaTabella(daPagareAdessoDiTobia({ cifra: 5000 }))).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 0, fuori: 0, da_versare: 5000 });
    });

    test('due rate da € 94,95 segnalate con € 64,95 di bonifico: gli altri € 30,00 sono del credito, come nella matrice', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id <= 52 ? rataDelBonifico({ ...r, segnalazione: 'in_verifica', di_serie: false }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 130, numero_rate: 3, in_verifica: [{ importo: 6495, giorno: '2026-12-20', numero_rate: 2, dal_credito: 3000 }] }, rate);

        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 3000, in_verifica: 6495, fuori: 0, da_versare: 130 });

        // La stessa differenza senza credito chiesto (il resto di una rata risalito dopo la segnalazione): il credito non c'entra, e non si nomina.
        const senzaCredito = { ...elenco, in_verifica: [{ importo: 6495, giorno: '2026-12-20', numero_rate: 2, dal_credito: 0 }] };
        expect(contoDellaTabella(senzaCredito)).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 9495, fuori: 0, da_versare: 130 });
    });

    test('il credito si toglie anche da una rata che non si segnala: € 44,95 con € 30,00 di credito resta fuori per € 14,95', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 52 ? rataDelBonifico({ ...r, chiave: null, di_serie: false, dal_credito_ora: 3000, da_versare: 1495 }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 5130, numero_rate: 4 }, rate);

        expect(sommaDaVersare(rateFuoriDallaCifra(elenco.rate))).toBe(1495);
        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 3000, in_verifica: 0, fuori: 1495, da_versare: 5130 });
    });

    test('una rata che non si segnala e che il credito paga tutta non è più da chiedere allo studio: è coperta', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 52 ? rataDelBonifico({ ...r, chiave: null, di_serie: false, dal_credito_ora: 4495, da_versare: 0 }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 5130, numero_rate: 4 }, rate);

        expect(rateFuoriDallaCifra(elenco.rate)).toEqual([]);
        expect(creditoSulleRateFuori(elenco.rate)).toBe(4495);
        expect(pagataDalCredito(elenco.rate[1])).toBe(true);
        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 4495, in_verifica: 0, fuori: 0, da_versare: 5130 });
    });

    test('una rata che dal portale non si segnala (la 1, € 44,95) resta fuori dalla cifra, e il conto lo dice', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 52 ? rataDelBonifico({ ...r, chiave: null, di_serie: false }) : r));
        const elenco = daPagareAdessoDiTobia({ cifra: 5130, numero_rate: 4 }, rate);

        expect(rateFuoriDallaCifra(elenco.rate).map((r) => r.titolo)).toEqual(['Rata 1']);
        expect(soloRateFuori(elenco)).toBe(false);
        expect(contoDellaTabella(elenco)).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 0, fuori: 4495, da_versare: 5130 });
    });

    test('se restano solo rate che non si segnalano la cifra è la loro, mai € 0,00', () => {
        const nessuna = RATE_DI_TOBIA.map((r) => rataDelBonifico({ ...r, chiave: null, di_serie: false }));
        const elenco = daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0 }, nessuna);

        expect(soloRateFuori(elenco)).toBe(true);
        // Uguale a «In tutto»: niente conto.
        expect(contoDellaTabella(elenco).da_versare).toBeNull();

        const conVerifica = RATE_DI_TOBIA.map((r) => rataDelBonifico({ ...r, di_serie: false, ...(r.rata_id <= 52 ? { segnalazione: 'in_verifica' as const } : { chiave: null }) }));
        const misto = daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0, in_verifica: [{ importo: 9495, giorno: '2026-12-20', numero_rate: 2 }] }, conVerifica);
        expect(contoDellaTabella(misto)).toEqual({ in_tutto: 9625, dal_credito: 0, in_verifica: 9495, fuori: 0, da_versare: 130 });
    });
});

describe('restoDaVersare (Coda 1219)', () => {
    test('Conti: € 308,40 sulla rata 0, € 255,61 già segnalati, da versare € 52,79', () => {
        expect(restoDaVersare({ residuo: 30840, gia_segnalato: 25561, da_versare: 5279 })).toEqual({
            chiave: 'portale.bonifico.gia_segnalati_da_versare',
            cifre: { segnalato: 25561, importo: 5279 },
        });
    });

    test('con il credito, o con tutti e due, la frase cambia; una rata che si versa tutta non ne ha', () => {
        expect(restoDaVersare({ residuo: 5000, dal_credito_ora: 3000, da_versare: 2000 })).toEqual({ chiave: 'portale.bonifico.dal_credito_da_versare', cifre: { credito: 3000, importo: 2000 } });
        expect(restoDaVersare({ residuo: 5000, dal_credito_ora: 1000, gia_segnalato: 3000, da_versare: 1000 })).toEqual({
            chiave: 'portale.bonifico.dal_credito_e_segnalati_da_versare',
            cifre: { credito: 1000, segnalato: 3000, importo: 1000 },
        });
        expect(restoDaVersare({ residuo: 5000, da_versare: 5000 })).toBeNull();
    });
});

describe('vociDellaMatrice (Coda 1219)', () => {
    const bonifico = { importo: 25561, giorno: '2027-03-10', credito: false };

    test('Conti: le rate € 564,02, meno i € 255,61 in verifica dal 10/03, fa € 308,41; la voce è una sola', () => {
        expect(vociDellaMatrice(30841, 0, 25561, [bonifico])).toEqual([
            { chiave: 'le-rate', importo: 56402 },
            { chiave: 'in-verifica', importo: 25561, giorno: '2027-03-10', meno: true },
        ]);
    });

    test('il bonifico in verifica paga anche un\'altra rata, già tutta segnalata: la parte ha la sua voce, e il bonifico si legge a parte', () => {
        expect(vociDellaMatrice(5279, 0, 25561, [{ ...bonifico, importo: 40000 }]).map((v) => [v.chiave, v.importo, v.meno ?? false])).toEqual([
            ['le-rate', 30840, false], ['gia-segnalati', 25561, true], ['in-verifica', 40000, false],
        ]);
    });

    test('come prima: solo il credito; solo un bonifico in verifica; la richiesta del credito non è un bonifico', () => {
        expect(vociDellaMatrice(6625, 3000, 0, []).map((v) => [v.chiave, v.importo])).toEqual([['le-rate', 9625], ['dal-credito', 3000]]);
        expect(vociDellaMatrice(130, 0, 0, [{ ...bonifico, importo: 9495 }]).map((v) => [v.chiave, v.meno ?? false])).toEqual([['in-verifica', false]]);
        expect(vociDellaMatrice(130, 0, 0, [{ ...bonifico, credito: true }])).toEqual([]);
    });
});

describe('pagataDalCredito e pagataInParteDalCredito', () => {
    const riga = (campi: Parameters<typeof rataDelBonifico>[0]) => rataDaPagareAdesso(rataDelBonifico({ residuo: 5000, ...campi }));

    test('tutta dal credito di adesso: coperta, non in parte', () => {
        const r = riga({ dal_credito_ora: 5000, da_versare: 0 });

        expect(pagataDalCredito(r)).toBe(true);
        expect(pagataInParteDalCredito(r)).toBe(false);
    });

    test('in parte: «€ 30,00 dal tuo credito: da versare € 20,00»', () => {
        const r = riga({ dal_credito_ora: 3000, da_versare: 2000 });

        expect(pagataDalCredito(r)).toBe(false);
        expect(pagataInParteDalCredito(r)).toBe(true);
    });

    test('coperta per il server (decisione 1536); una rata in verifica non è mai «coperta»', () => {
        expect(pagataDalCredito(rataDaPagareAdesso(rataDelBonifico({ di_serie: false }), { coperta: true }))).toBe(true);
        expect(pagataDalCredito(riga({ dal_credito_ora: 5000, da_versare: 0, segnalazione: 'in_verifica' }))).toBe(false);
    });

    test('una rata da versare a € 0,00 senza credito non è «coperta»', () => {
        expect(pagataDalCredito(riga({ dal_credito_ora: 0, da_versare: 0 }))).toBe(false);
    });
});
