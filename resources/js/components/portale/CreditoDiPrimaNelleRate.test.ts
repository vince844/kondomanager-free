// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il credito degli anni prima già messo nelle rate, nelle pagine del portale (1.13.0-beta.6, decisione 1537 (2)). Il caso di Mario Rossi: € 100,00
 * di credito «a esaurimento» e rate da € 83,00. Il server manda `dal_credito` su ogni rata (il dovuto è già al netto); la pagina scrive:
 * - in «Tutte le rate», sotto il titolo, `[data-campo="dal-credito"]`: «Coperta dal tuo credito» (`portale.rate.coperta`) per la rata 1, a € 0,00;
 *   «€ 17,00 già scalati dal tuo credito» (`portale.rate.dal_credito`) per la rata 2 da € 66,00, sopra la nota «fra 19 giorni»;
 * - in «Da pagare adesso», sotto la scadenza della rata 2, la stessa frase dei € 17,00;
 * - nel cassetto del punto della linea: «coperta dal tuo credito» al posto di «pagata», e «€ 17,00 già scalati dal tuo credito» dopo lo stato.
 * Le rate di più unità accorpate sommano la parte. Il componente non calcola niente: legge le cifre del server.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { DaPagareAdesso as Elenco, ParteDelPunto, RataDellaPersona, UnitaDellaPersona } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const RateDellUnita = (await import('./RateDellUnita.vue')).default;
const DaPagareAdesso = (await import('./DaPagareAdesso.vue')).default;
const { creditoDiPrima, rateAccorpate } = await import('@/lib/portale/posizione');
const { pezziDelloStato } = await import('@/lib/portale/cassettoDelGiorno');

const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();

const rata = (titolo: string, cifre: Partial<RataDellaPersona>): RataDellaPersona => ({
    id: titolo, numero: Number(titolo.slice(-1)), titolo, sigla: `R${titolo.slice(-1)}`, nota: null, gestione: 'Ordinaria 2026', gestione_chiave: 'piano-1',
    scadenza: '2026-12-05', dovuto: 0, versato: 0, residuo: 0, credito: 0, dal_credito: 0, stato: 'pagata', giorni_ritardo: null, pregresso: false,
    segnalazione: null, promemoria: null, segnalabile: false, insieme: `rata-${titolo}`, ...cifre,
});

/** Mario Rossi il 17/12/2026: la rata 1 coperta, la rata 2 da € 66,00 con € 17,00 dal credito, la rata 3 non ancora richiesta. */
const ROSSI: UnitaDellaPersona = {
    id: 1, nome: 'Interno 1',
    rate: [
        rata('Rata 1', { dal_credito: 8300, stato: 'pagata' }),
        rata('Rata 2', { scadenza: '2027-01-05', dovuto: 6600, residuo: 6600, dal_credito: 1700, stato: 'da_pagare', nota: 'fra 19 giorni' }),
        rata('Rata 3', { scadenza: '2027-02-05', dovuto: 8300, residuo: 8300, stato: 'non_emessa', nota: 'lo studio la chiederà più avanti' }),
    ],
    gestioni: [{ chiave: 'piano-1', nome: 'Ordinaria 2026', nota: null, numero_rate: 3, totale: 14900, assemblea_href: null }],
    totali: { dovuto: 14900, versato: 0, residuo: 6600 },
};

describe('creditoDiPrima — la regola della riga', () => {
    test('dovuto a zero: coperta; dovuto sopra zero: la parte; senza credito di prima: niente', () => {
        expect(creditoDiPrima(0, 8300)).toEqual({ tipo: 'coperta' });
        expect(creditoDiPrima(6600, 1700)).toEqual({ tipo: 'parte', importo: 1700 });
        expect(creditoDiPrima(8300, 0)).toBeNull();
        expect(creditoDiPrima(8300, undefined)).toBeNull();
        // Una rata a credito senza credito di prima dentro (la rata 0) resta com'era.
        expect(creditoDiPrima(0, 0)).toBeNull();
    });
});

describe('RateDellUnita — il credito di prima sotto il titolo', () => {
    test('Rossi: la rata 1 «Coperta dal tuo credito», la rata 2 «€ 17,00 già scalati dal tuo credito» sopra la nota, la rata 3 niente', async () => {
        const w = mount(RateDellUnita, { props: { unita: ROSSI } as never });
        await w.find('[data-azione="apri-piano"]').trigger('click');
        const righe = w.findAll('[data-rata]');

        expect(righe.map((r) => r.find('[data-campo="dal-credito"]').exists())).toEqual([true, true, false]);
        expect(righe[0].find('[data-campo="dal-credito"]').text()).toBe('portale.rate.coperta');
        expect(piano(righe[1].find('[data-campo="dal-credito"]').text())).toBe('portale.rate.dal_credito {"importo":"€ 17,00"}');
        // «€» prima della cifra, con lo spazio che non va a capo.
        expect(righe[1].find('[data-campo="dal-credito"]').text()).toContain(`€${String.fromCharCode(160)}17,00`);
        expect(righe[1].find('[data-campo="nota"]').text()).toBe('fra 19 giorni');
        expect(piano(righe[0].find('[data-campo="dovuto"]').text())).toBe('€ 0,00');
        expect(piano(righe[1].find('[data-campo="dovuto"]').text())).toBe('€ 66,00');
    });

    test('due unità sulla stessa rata: la riga accorpata somma la parte già scalata', () => {
        const due: UnitaDellaPersona[] = [
            { ...ROSSI, rate: [ROSSI.rate[1]] },
            { ...ROSSI, id: 2, nome: 'Box 2', rate: [{ ...ROSSI.rate[1], id: 'Rata 2-box', dovuto: 1000, residuo: 1000, dal_credito: 500 }] },
        ];
        const accorpate = rateAccorpate(due)!;

        expect(accorpate.rate).toHaveLength(1);
        expect([accorpate.rate[0].dovuto, accorpate.rate[0].dal_credito]).toEqual([7600, 2200]);
    });
});

describe('DaPagareAdesso — la rata 2 dice la parte già scalata', () => {
    test('sotto «da pagare entro il 05/01/2027» la riga dei € 17,00; una rata senza credito di prima non ce l\'ha', () => {
        const elenco: Elenco = {
            rate: [
                { id: 'rata-2', titolo: 'Rata 2', unita: 'Interno 1', gestione: 'Ordinaria 2026', scadenza: '2027-01-05', scaduta: false, giorni_ritardo: null,
                    residuo: 6600, dal_credito: 1700, segnalazione: null, promemoria: null, segnalabile: true },
                { id: 'rata-7', titolo: 'Rata 7', unita: 'Interno 1', gestione: 'Ordinaria 2026', scadenza: '2026-11-05', scaduta: true, giorni_ritardo: 42,
                    residuo: 8300, dal_credito: 0, segnalazione: null, promemoria: null, segnalabile: true },
            ],
            scadute: 1, scaduto: 8300, totale: 14900, copre: null,
        };
        const righe = mount(DaPagareAdesso, { props: { elenco, credito: 0 } }).findAll('[data-da-pagare]');

        expect(piano(righe[0].find('[data-campo="dal-credito"]').text())).toBe('portale.rate.dal_credito {"importo":"€ 17,00"}');
        expect(piano(righe[0].find('[data-campo="residuo"]').text())).toBe('€ 66,00');
        expect(righe[1].find('[data-campo="dal-credito"]').exists()).toBe(false);
    });
});

describe('pezziDelloStato — il cassetto del punto', () => {
    const parte = (cifre: Partial<ParteDelPunto>): ParteDelPunto => ({
        id: 'rata-1', titolo: 'Rata 1', unita: null, piano: 'Ordinaria 2026', importo: 0, versato: 0, residuo: 0, dal_credito: 0, stato: 'pagata',
        pagata_il: null, giorni_ritardo: null, ...cifre,
    });

    test('la rata 1 di Rossi è «coperta dal tuo credito», non «pagata»', () => {
        expect(pezziDelloStato(parte({ dal_credito: 8300 }))).toEqual([{ chiave: 'coperta' }]);
    });

    test('la rata 2 di Rossi: lo stato e «€ 17,00 già scalati dal tuo credito»', () => {
        expect(pezziDelloStato(parte({ importo: 6600, residuo: 6600, dal_credito: 1700, stato: 'da_pagare' })))
            .toEqual([{ chiave: 'stato', stato: 'da_pagare' }, { chiave: 'dal_credito', importo: 1700 }]);
    });

    test('non ancora richiesta e coperta; a credito e coperta; senza credito di prima come prima', () => {
        expect(pezziDelloStato(parte({ dal_credito: 8300, stato: 'non_emessa' }))).toEqual([{ chiave: 'stato', stato: 'non_emessa' }, { chiave: 'coperta' }]);
        expect(pezziDelloStato(parte({ dal_credito: 8300, stato: 'credito' }))).toEqual([{ chiave: 'stato', stato: 'credito' }, { chiave: 'coperta' }]);
        expect(pezziDelloStato(parte({ importo: 8300, versato: 8300, pagata_il: '2026-12-10' }))).toEqual([{ chiave: 'pagata_il', giorno: '2026-12-10' }]);
    });
});
