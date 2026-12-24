// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La riga rapida in testa all'estratto conto di una persona, con le frasi della bozza: le rate non pagate degli anni prima (un anno, più anni) con
 * l'anno che porta a quell'esercizio nella stessa pagina, il saldo riportato a debito con l'origine, il credito riportato, e niente quando non c'è
 * niente da dire; il conguaglio di un passaggio rimasto nei saldi di un anno prima (1222). I dati li prepara il server (`RigaRapidaDellEstrattoConto`, provata in `Beta2_113RigaRapidaEstrattoContoTest`).
 *
 * Che cosa NON copre: la pagina intera, il disegno a video.
 */

import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import RigaRapidaAnniPrima, { type RigaRapida } from './RigaRapidaAnniPrima.vue';

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const Link = { props: ['href'], template: '<a :href="href"><slot /></a>' };
const indirizzoDi = (id: number) => `/estratto?esercizi=${id}`;
const monta = (riga: RigaRapida | null) => (w = mount(RigaRapidaAnniPrima, { props: { riga, indirizzoDi }, global: { stubs: { Link } } }));
/** Le parti della riga una dopo l'altra: fra l'una e l'altra a video c'è lo spazio del `gap`. */
const testo = () => [...w!.get('[data-testid="riga-rapida"]').element.children].map((c) => c.textContent ?? '').join(' ').replace(/\s+/g, ' ');

const unAnno: RigaRapida = { rate: [{ esercizio_id: 25, anno: '2025', numero: 1, totale_cents: 18900 }], rate_totale_cents: 18900, saldi: [] };
const piuAnniESaldo: RigaRapida = {
    rate: [{ esercizio_id: 24, anno: '2024', numero: 2, totale_cents: 30000 }, { esercizio_id: 25, anno: '2025', numero: 1, totale_cents: 18900 }],
    rate_totale_cents: 48900,
    saldi: [{ importo_cents: 45000, etichetta: 'pregresso dell\'esercizio 2023', esercizio_origine_anno: '2023', unita: null }],
};

describe('RigaRapidaAnniPrima', () => {
    test('un anno: «Rate non pagate degli anni prima: € 189,00 (2025)», con il badge «Dagli anni prima»', () => {
        monta(unAnno);
        expect(testo()).toBe('Dagli anni prima Rate non pagate degli anni prima: € 189,00 (2025)');
    });

    test('più anni: prima il totale, poi ogni anno dal più vecchio, l\'ultimo con «e»; e il saldo riportato con la sua origine', () => {
        monta(piuAnniESaldo);
        expect(testo()).toBe('Dagli anni prima Rate non pagate degli anni prima: € 489,00, € 300,00 (2024) e € 189,00 (2025) Saldo riportato: € 450,00, pregresso dell\'esercizio 2023');
    });

    test('l\'anno è un collegamento alla stessa pagina con esercizi=<id dell\'esercizio>', () => {
        monta(piuAnniESaldo);
        const collegamenti = w!.findAll('a');
        expect(collegamenti.map((a) => a.text())).toEqual(['2024', '2025']);
        expect(collegamenti.map((a) => a.attributes('href'))).toEqual(['/estratto?esercizi=24', '/estratto?esercizi=25']);
    });

    test('il solo saldo a debito, senza rate: niente frase delle rate', () => {
        monta({ rate: [], rate_totale_cents: 0, saldi: piuAnniESaldo.saldi });
        expect(testo()).toBe('Dagli anni prima Saldo riportato: € 450,00, pregresso dell\'esercizio 2023');
        expect(w!.findAll('a')).toHaveLength(0);
    });

    test('il saldo a credito: «Credito riportato: € 120,00», con «, dall\'esercizio 2025» se l\'origine è nota', () => {
        monta({ rate: [], rate_totale_cents: 0, saldi: [{ importo_cents: -12000, etichetta: 'pregresso dell\'esercizio 2025', esercizio_origine_anno: '2025', unita: null }] });
        expect(testo()).toBe('Dagli anni prima Credito riportato: € 120,00, dall\'esercizio 2025');
        w!.unmount();
        monta({ rate: [], rate_totale_cents: 0, saldi: [{ importo_cents: -12000, etichetta: 'origine non dichiarata', esercizio_origine_anno: null, unita: null }] });
        expect(testo()).toBe('Dagli anni prima Credito riportato: € 120,00');
    });

    test('un saldo con l\'origine non dichiarata a debito dice «origine non dichiarata»', () => {
        monta({ rate: [], rate_totale_cents: 0, saldi: [{ importo_cents: 8000, etichetta: 'origine non dichiarata', esercizio_origine_anno: null, unita: null }] });
        expect(testo()).toBe('Dagli anni prima Saldo riportato: € 80,00, origine non dichiarata');
    });

    test('un saldo dell\'unità dice l\'unità: «Saldo riportato sull\'unità Int. 1: € 450,00, …» e «Credito riportato sull\'unità Int. 1: € 120,00»', () => {
        monta({ rate: [], rate_totale_cents: 0, saldi: [{ importo_cents: 45000, etichetta: 'pregresso dell\'esercizio 2023', esercizio_origine_anno: '2023', unita: 'Int. 1' }] });
        expect(testo()).toBe('Dagli anni prima Saldo riportato sull\'unità Int. 1: € 450,00, pregresso dell\'esercizio 2023');
        w!.unmount();
        monta({ rate: [], rate_totale_cents: 0, saldi: [{ importo_cents: -12000, etichetta: 'origine non dichiarata', esercizio_origine_anno: null, unita: 'Int. 1' }] });
        expect(testo()).toBe('Dagli anni prima Credito riportato sull\'unità Int. 1: € 120,00');
    });

    test('dopo una successione: l\'erede legge da chi arriva, la sua parte del saldo intero, e il defunto quanto è passato agli eredi', () => {
        const saldo = { etichetta: 'pregresso dell\'esercizio 2025', esercizio_origine_anno: '2025', unita: null };
        const conIlSaldo = (altro: Partial<RigaRapida['saldi'][number]> & { importo_cents: number }) => {
            w?.unmount();
            monta({ rate: [], rate_totale_cents: 0, saldi: [{ ...saldo, ...altro }] });
            return testo();
        };
        expect(conIlSaldo({ importo_cents: 30000, ereditato_da: 'Sarti' })).toBe('Dagli anni prima Saldo riportato, ereditato da Sarti: € 300,00, pregresso dell\'esercizio 2025');
        expect(conIlSaldo({ importo_cents: 15000, di_cents: 30000, ereditato_da: 'Sarti' })).toBe('Dagli anni prima Saldo riportato, ereditato da Sarti: € 150,00 di € 300,00, pregresso dell\'esercizio 2025');
        expect(conIlSaldo({ importo_cents: 15000, di_cents: 30000, ereditato_da: 'Sarti', unita: 'Int. 1' }))
            .toBe('Dagli anni prima Saldo riportato sull\'unità Int. 1, ereditato da Sarti: € 150,00 di € 300,00, pregresso dell\'esercizio 2025');
        expect(conIlSaldo({ importo_cents: 10000, di_cents: 30000, agli_eredi_cents: 20000 }))
            .toBe('Dagli anni prima Saldo riportato: € 100,00 di € 300,00, pregresso dell\'esercizio 2025; € 200,00 sono passati agli eredi');
        expect(conIlSaldo({ importo_cents: -6000, di_cents: -12000, ereditato_da: 'Sarti' })).toBe('Dagli anni prima Credito riportato, ereditato da Sarti: € 60,00 di € 120,00, dall\'esercizio 2025');
    });

    test('il grassetto come la bozza: con più anni solo il totale, con un anno solo l\'importo', () => {
        monta(piuAnniESaldo);
        const grassetti = () => w!.findAll('[data-testid="riga-rapida-rate"] span.font-semibold').map((e) => e.text());
        expect(grassetti()).toEqual(['€ 489,00']);
        w!.unmount();
        monta(unAnno);
        expect(grassetti()).toEqual(['€ 189,00']);
    });

    test('senza riga (null) o con una riga vuota non c\'è niente', () => {
        monta(null);
        expect(w!.find('[data-testid="riga-rapida"]').exists()).toBe(false);
        w!.unmount();
        monta({ rate: [], rate_totale_cents: 0, saldi: [] });
        expect(w!.find('[data-testid="riga-rapida"]').exists()).toBe(false);
        w!.unmount();
        monta({ rate: [], rate_totale_cents: 0, saldi: [], conguagli: [], anno_in_corso: '2027' });
        expect(w!.find('[data-testid="riga-rapida"]').exists()).toBe(false);
    });

    // Decisione 1222 (1): la vendita Ugo → Elsa del 01/07/2026, la coppia di € 1.814,79 nei saldi del 2026 che nessun piano ha preso.
    test('il conguaglio di un passaggio rimasto in un anno prima: da versare per chi entra, di credito per chi esce', () => {
        monta({ rate: [], rate_totale_cents: 0, saldi: [], conguagli: [{ importo_cents: 181479, passaggio: 'della vendita del 1 luglio 2026', anno: '2026' }], anno_in_corso: '2027' });
        expect(testo()).toBe('Dagli anni prima Conguaglio della vendita del 1 luglio 2026: € 1.814,79 da versare (2026), lo prende un piano rate del 2027');
        w!.unmount();
        monta({ rate: [], rate_totale_cents: 0, saldi: [], conguagli: [{ importo_cents: -181479, passaggio: 'della vendita del 1 luglio 2026', anno: '2026' }], anno_in_corso: '2027' });
        expect(testo()).toBe('Dagli anni prima Conguaglio della vendita del 1 luglio 2026: € 1.814,79 di credito (2026), lo prende un piano rate del 2027');
    });

    test('il conguaglio sta dopo le rate degli anni prima', () => {
        monta({ ...unAnno, conguagli: [{ importo_cents: 181479, passaggio: 'della vendita del 1 luglio 2026', anno: '2026' }], anno_in_corso: '2027' });
        const parti = w!.findAll('[data-testid^="riga-rapida-"]').map((x) => x.attributes('data-testid'));
        expect(parti.indexOf('riga-rapida-rate')).toBeLessThan(parti.indexOf('riga-rapida-conguaglio'));
    });
});
