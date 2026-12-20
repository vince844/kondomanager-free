// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le voci del menu del portale (compito 1, fase 1): `resources/js/lib/portale/menu.ts` esporta quattro funzioni pure.
 *
 * - `vociDelMenu(puo, esiste, conteggi)`: le voci, in quest'ordine: `casa`, `posizione`, `assemblee` (gruppo `tu`), poi
 *   `bacheca`, `segnalazioni`, `documenti`, `agenda` (gruppo `palazzo`). Una voce entra solo se `esiste(<rotta>)` è vero e,
 *   dove c'è, se `puo(<permesso>)` è vero. Ogni voce è `{ chiave, etichetta, rotta, gruppo, conteggio }`, con `etichetta`
 *   `portale.menu.<chiave>`; `conteggio` è `conteggi.assemblee` per `assemblee`, `conteggi.documenti` per `documenti`, `0`
 *   per le altre.
 * - `vociDellaBarra(voci)`: al telefono, fra `casa`, `posizione`, `segnalazioni`, `bacheca` (in quest'ordine) quelle che ci
 *   sono, poi sempre la voce `altro` (`{ chiave: 'altro', etichetta: 'portale.menu.altro', rotta: null, conteggio:
 *   contoDiAltro(voci) }`). Nella barra la voce `posizione` ha la parola corta, `portale.menu.posizione_breve` («Posizione»,
 *   decisione del 22/11/2026, come nella bozza); il resto della voce è lo stesso.
 * - `vociDiAltro(voci)`: le voci che non stanno nella barra, nell'ordine del menu.
 * - `contoDiAltro(voci)`: il numero sul pulsante «Altro»: il `conteggio` di «Assemblee» se «Assemblee» sta in «Altro», `0`
 *   altrimenti. I documenti nuovi non entrano: si leggono dentro il foglio, «4 nuovi» in grigio (giro di correzioni 1; la
 *   bozza, scena 2: «1» sul pulsante con un'assemblea convocata e quattro documenti nuovi).
 */

import { describe, expect, test } from 'vitest';
import { contoDiAltro, vociDelMenu, vociDellaBarra, vociDiAltro } from './menu';

const PERMESSI = {
    bacheca: 'Visualizza comunicazioni',
    segnalazioni: 'Visualizza segnalazioni',
    documenti: 'Visualizza documenti archivio',
    agenda: 'Visualizza scadenze in agenda',
} as const;

const ROTTE = {
    casa: 'user.dashboard',
    posizione: 'user.posizione',
    assemblee: 'user.assemblee.index',
    bacheca: 'user.comunicazioni.index',
    segnalazioni: 'user.segnalazioni.index',
    documenti: 'user.categorie-documenti.index',
    agenda: 'user.eventi.index',
} as const;

const tutto = () => true;
const niente = () => false;
const senza = (...tolti: string[]) => (nome: string) => !tolti.includes(nome);
const CONTEGGI = { assemblee: 1, documenti: 4 };
const chiavi = (voci: { chiave: string }[]) => voci.map((v) => v.chiave);

describe('vociDelMenu', () => {
    test('con tutti i permessi e tutte le rotte: sette voci, in quest\'ordine, con la loro forma', () => {
        expect(vociDelMenu(tutto, tutto, CONTEGGI)).toEqual([
            { chiave: 'casa', etichetta: 'portale.menu.casa', rotta: 'user.dashboard', gruppo: 'tu', conteggio: 0 },
            { chiave: 'posizione', etichetta: 'portale.menu.posizione', rotta: 'user.posizione', gruppo: 'tu', conteggio: 0 },
            { chiave: 'assemblee', etichetta: 'portale.menu.assemblee', rotta: 'user.assemblee.index', gruppo: 'tu', conteggio: 1 },
            { chiave: 'bacheca', etichetta: 'portale.menu.bacheca', rotta: 'user.comunicazioni.index', gruppo: 'palazzo', conteggio: 0 },
            { chiave: 'segnalazioni', etichetta: 'portale.menu.segnalazioni', rotta: 'user.segnalazioni.index', gruppo: 'palazzo', conteggio: 0 },
            { chiave: 'documenti', etichetta: 'portale.menu.documenti', rotta: 'user.categorie-documenti.index', gruppo: 'palazzo', conteggio: 4 },
            { chiave: 'agenda', etichetta: 'portale.menu.agenda', rotta: 'user.eventi.index', gruppo: 'palazzo', conteggio: 0 },
        ]);
    });

    test('senza nessun permesso restano le tre voci che non ne chiedono uno', () => {
        expect(chiavi(vociDelMenu(niente, tutto, CONTEGGI))).toEqual(['casa', 'posizione', 'assemblee']);
    });

    test.each(Object.entries(PERMESSI))('senza il permesso della voce «%s» manca solo quella', (chiave, permesso) => {
        const attese = Object.keys(ROTTE).filter((c) => c !== chiave);

        expect(chiavi(vociDelMenu(senza(permesso), tutto, CONTEGGI))).toEqual(attese);
    });

    test('ogni permesso si chiede con il suo nome esatto', () => {
        const chiesti = new Set<string>();
        vociDelMenu((permesso) => {
            chiesti.add(permesso);

            return true;
        }, tutto, CONTEGGI);

        expect([...chiesti].sort()).toEqual(Object.values(PERMESSI).sort());
    });

    test.each(Object.entries(ROTTE))('se la rotta della voce «%s» non esiste, la voce non c\'è', (chiave, rotta) => {
        const attese = Object.keys(ROTTE).filter((c) => c !== chiave);

        expect(chiavi(vociDelMenu(tutto, senza(rotta), CONTEGGI))).toEqual(attese);
    });

    test('fuori dall\'anteprima «La mia posizione» e «Assemblee» non ci sono ancora: il menu si apre lo stesso', () => {
        expect(chiavi(vociDelMenu(tutto, senza('user.posizione', 'user.assemblee.index'), CONTEGGI))).toEqual(['casa', 'bacheca', 'segnalazioni', 'documenti', 'agenda']);
    });

    test('il permesso non basta senza la rotta, e la rotta non basta senza il permesso', () => {
        expect(chiavi(vociDelMenu(senza(PERMESSI.agenda), senza('user.eventi.index'), CONTEGGI))).not.toContain('agenda');
        expect(chiavi(vociDelMenu(senza(PERMESSI.bacheca), tutto, CONTEGGI))).not.toContain('bacheca');
        expect(chiavi(vociDelMenu(tutto, senza('user.comunicazioni.index'), CONTEGGI))).not.toContain('bacheca');
    });

    test('i numeri vanno solo ad «Assemblee» e a «Documenti»', () => {
        const voci = vociDelMenu(tutto, tutto, { assemblee: 7, documenti: 0 });

        expect(voci.map((v) => [v.chiave, v.conteggio])).toEqual([
            ['casa', 0], ['posizione', 0], ['assemblee', 7], ['bacheca', 0], ['segnalazioni', 0], ['documenti', 0], ['agenda', 0],
        ]);
    });
});

describe('vociDellaBarra: al telefono', () => {
    test('con tutte le voci: Casa, La mia posizione, Segnalazioni, Bacheca, e «Altro»', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI);
        const barra = vociDellaBarra(voci);

        expect(chiavi(barra)).toEqual(['casa', 'posizione', 'segnalazioni', 'bacheca', 'altro']);
        expect(barra.slice(0, 4)).toEqual([voci[0], { ...voci[1], etichetta: 'portale.menu.posizione_breve' }, voci[4], voci[3]]);
    });

    test('nella barra «La mia posizione» si chiama «Posizione»; nel menu resta com\'è', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI);

        expect(vociDellaBarra(voci).find((v) => v.chiave === 'posizione')!.etichetta).toBe('portale.menu.posizione_breve');
        expect(voci[1].etichetta).toBe('portale.menu.posizione');
        expect(vociDiAltro(voci).every((v) => v.etichetta === `portale.menu.${v.chiave}`)).toBe(true);
    });

    test('«Altro» c\'è sempre, con il numero delle assemblee convocate', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI);
        const altro = vociDellaBarra(voci).at(-1)!;

        expect(altro).toMatchObject({ chiave: 'altro', etichetta: 'portale.menu.altro', rotta: null, conteggio: 1 });
        expect(vociDellaBarra([]).map((v) => v.chiave)).toEqual(['altro']);
        expect(vociDellaBarra([]).at(-1)).toMatchObject({ chiave: 'altro', conteggio: 0 });
    });

    test('una voce che non c\'è lascia il posto vuoto: la barra non prende un\'altra voce al suo posto', () => {
        expect(chiavi(vociDellaBarra(vociDelMenu(senza(PERMESSI.bacheca), tutto, CONTEGGI)))).toEqual(['casa', 'posizione', 'segnalazioni', 'altro']);
        expect(chiavi(vociDellaBarra(vociDelMenu(niente, tutto, CONTEGGI)))).toEqual(['casa', 'posizione', 'altro']);
        expect(chiavi(vociDellaBarra(vociDelMenu(tutto, senza('user.posizione'), CONTEGGI)))).toEqual(['casa', 'segnalazioni', 'bacheca', 'altro']);
    });

    test('non cambia le voci che riceve', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI);
        const prima = JSON.parse(JSON.stringify(voci));
        vociDellaBarra(voci);
        vociDiAltro(voci);
        contoDiAltro(voci);

        expect(voci).toEqual(prima);
    });
});

describe('vociDiAltro e contoDiAltro', () => {
    test('le voci che non stanno nella barra, nell\'ordine del menu', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI);

        expect(vociDiAltro(voci)).toEqual([voci[2], voci[5], voci[6]]);
        expect(chiavi(vociDiAltro(voci))).toEqual(['assemblee', 'documenti', 'agenda']);
    });

    test('senza permessi in «Altro» resta «Assemblee»', () => {
        expect(chiavi(vociDiAltro(vociDelMenu(niente, tutto, CONTEGGI)))).toEqual(['assemblee']);
    });

    test('il numero di «Altro» è quello delle assemblee convocate, senza i documenti (la bozza, scena 2)', () => {
        expect(contoDiAltro(vociDelMenu(tutto, tutto, CONTEGGI))).toBe(1);
        expect(contoDiAltro(vociDelMenu(senza(PERMESSI.documenti), tutto, CONTEGGI))).toBe(1);
        expect(contoDiAltro(vociDelMenu(tutto, tutto, { assemblee: 0, documenti: 4 }))).toBe(0);
        expect(contoDiAltro(vociDelMenu(tutto, tutto, { assemblee: 0, documenti: 0 }))).toBe(0);
        expect(contoDiAltro(vociDelMenu(tutto, senza('user.assemblee.index'), { assemblee: 3, documenti: 2 }))).toBe(0);
    });

    test('il numero di una voce della barra non entra in «Altro»', () => {
        const voci = vociDelMenu(tutto, tutto, CONTEGGI).map((v) => (v.chiave === 'bacheca' ? { ...v, conteggio: 9 } : v));

        expect(contoDiAltro(voci)).toBe(1);
    });
});
