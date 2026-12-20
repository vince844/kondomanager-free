// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole della Casa rivista (compito 9, fase 1; decisione 724, bozza `portale_casa_rivista_bozza.html`), in
 * `resources/js/lib/portale/casa.ts`, accanto a quelle del compito 1:
 * - `statoDellaCosa(cosa)`: il badge in cima alla card di «Da fare per te», `{ testo, tono }`, o `null` senza stato. Il testo dai
 *   testi della Casa, con il giorno corto («15/08»): `scaduta` → «Scaduta · 15/08» (`critico`), `da_rivedere` → «Bonifico da
 *   rivedere» (`avviso`), `da_pagare` → «Da pagare · 30/11» (`attenzione`), `entro` → «Entro il 15/12» (`assemblea`),
 *   `da_confermare` → «Da confermare» (`informazione`);
 * - `tonoDellaCosa(cosa)`: il tono dell'icona della card: quello del badge, e senza stato quello del tipo (`tonoDelDaFare`);
 * - `classiDelTonoDelDaFare(tono)` accetta anche `critico`, con le classi rosa di `classiDelBadge('critico')`;
 * - `indiceDiOggi(rate)`: quante rate della linea del tempo sono passate (sono le prime): «oggi» sta prima della rata con
 *   quell'indice, o dopo l'ultima;
 * - `testoSottoLaRata(rata)`: la riga sotto il giorno e la cifra: «pagata il 12/08» per una rata pagata con il giorno,
 *   altrimenti la parola dello stato in minuscolo («da pagare», «non ancora richiesta»);
 * - `classiDelPuntoDellaRata(stato)`: il pallino della linea del tempo: pieno verde per `pagata` e `credito`, anello ambra per
 *   `da_pagare` e `parziale`, anello rosa per `scaduta`, tratteggiato grigio per `non_emessa`.
 *
 * I colori restano tutti qui: nei `.vue` del portale non ce ne sono (`PortaleCorrezioni1Test.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import type { CosaDaFare, RataNelGrafico, StatoRata } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

const { casaDelCaso, casaDelPalazzo } = await import('./casiDiProva');
const { classiDelBadge, classiDelPuntoDellaRata, classiDelTonoDelDaFare, indiceDiOggi, statoDellaCosa, testoSottoLaRata, tonoDelDaFare, tonoDellaCosa } = await import('./casa');

const cosa = (id: string): CosaDaFare => {
    const trovata = casaDelCaso('tutti').da_fare.concat(casaDelCaso('con_assemblea').da_fare).find((c) => c.id === id);
    if (!trovata) {
        throw new Error(id);
    }
    return trovata;
};
const rata = (stato: StatoRata, pagata_il: string | null = null, passata = false): RataNelGrafico => ({ etichetta: '30/11', importo: 24500, stato, pagata_il, passata });

describe('il badge di una cosa da fare', () => {
    test('le cinque parole, con il giorno corto dove serve, e i loro toni', () => {
        expect(statoDellaCosa(cosa('rata-990200'))).toEqual({ testo: 'portale.casa.stato.scaduta {"giorno":"15/08"}', tono: 'critico' });
        expect(statoDellaCosa(cosa('rata-990203'))).toEqual({ testo: 'portale.casa.stato.da_rivedere', tono: 'avviso' });
        expect(statoDellaCosa(cosa('rata-990104'))).toEqual({ testo: 'portale.casa.stato.da_pagare {"giorno":"30/11"}', tono: 'attenzione' });
        expect(statoDellaCosa(cosa('delega-990801'))).toEqual({ testo: 'portale.casa.stato.entro {"giorno":"15/12"}', tono: 'assemblea' });
        expect(statoDellaCosa(cosa('conferma-991012'))).toEqual({ testo: 'portale.casa.stato.da_confermare', tono: 'informazione' });
    });

    test('un verbale nuovo non ha badge', () => {
        expect(statoDellaCosa(cosa('verbale-990803'))).toBeNull();
    });

    test('il tono dell\'icona è quello del badge; senza badge quello del tipo', () => {
        expect(tonoDellaCosa(cosa('rata-990200'))).toBe('critico');
        expect(tonoDellaCosa(cosa('rata-990203'))).toBe('avviso');
        expect(tonoDellaCosa(cosa('rata-990104'))).toBe('attenzione');
        expect(tonoDellaCosa(cosa('verbale-990803'))).toBe(tonoDelDaFare('verbale'));
    });

    test('l\'icona rosa di una rata scaduta ha le classi del badge «critico»', () => {
        expect(classiDelTonoDelDaFare('critico')).toBe(classiDelBadge('critico'));
        expect(classiDelTonoDelDaFare('critico')).toMatch(/\bdark:/);
    });
});

describe('la linea del tempo delle rate', () => {
    test('«oggi» sta dopo le rate passate: tre nel Condominio dei Tigli, nessuna per una gestione che comincia, tutte se sono passate tutte', () => {
        expect(indiceDiOggi(casaDelPalazzo(1).rate_grafico)).toBe(3);
        expect(indiceDiOggi(casaDelPalazzo(5).rate_grafico)).toBe(0);
        expect(indiceDiOggi([rata('pagata', '2026-08-12', true), rata('pagata', '2026-09-14', true)])).toBe(2);
        expect(indiceDiOggi([])).toBe(0);
    });

    test('sotto la rata: il giorno del pagamento per una pagata, altrimenti la parola del suo stato', () => {
        expect(testoSottoLaRata(rata('pagata', '2026-08-12', true))).toBe('portale.casa.linea.pagata_il {"giorno":"12/08"}');
        expect(testoSottoLaRata(rata('da_pagare'))).toBe('portale.casa.linea.stati.da_pagare');
        expect(testoSottoLaRata(rata('non_emessa'))).toBe('portale.casa.linea.stati.non_emessa');
        expect(testoSottoLaRata(rata('scaduta', null, true))).toBe('portale.casa.linea.stati.scaduta');
        expect(testoSottoLaRata(rata('parziale'))).toBe('portale.casa.linea.stati.parziale');
    });

    test('il pallino di ogni stato, con le classi del tema scuro dove serve', () => {
        for (const stato of ['pagata', 'parziale', 'da_pagare', 'scaduta', 'non_emessa', 'credito'] as StatoRata[]) {
            expect(classiDelPuntoDellaRata(stato).length, stato).toBeGreaterThan(0);
        }
        expect(classiDelPuntoDellaRata('pagata')).toMatch(/\bbg-emerald-/);
        expect(classiDelPuntoDellaRata('credito')).toMatch(/\bbg-emerald-/);
        expect(classiDelPuntoDellaRata('da_pagare')).toMatch(/\bborder-amber-/);
        expect(classiDelPuntoDellaRata('parziale')).toMatch(/\bborder-amber-/);
        expect(classiDelPuntoDellaRata('scaduta')).toMatch(/\bborder-rose-/);
        expect(classiDelPuntoDellaRata('non_emessa')).toMatch(/\bborder-dashed\b/);
        expect(classiDelPuntoDellaRata('scaduta')).toMatch(/\bdark:/);
    });
});
