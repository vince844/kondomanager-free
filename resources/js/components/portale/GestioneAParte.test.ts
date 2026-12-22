// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Una gestione che si paga a parte (`components/portale/GestioneAParte.vue`, 1.13.0-beta.6, Coda 1054, decisione 1611 (3)), nella forma del bollettino
 * (decisione 1630, scena 7): un secondo modulo, più piccolo, sotto quello del palazzo, con il suo conto, la sua cifra e il suo pulsante, che passa la
 * `chiave` del bonifico alla pagina. I casi: i lavori del tetto di Tobia Cecchino (la rata T1 da € 80,00 entro il 05/01/2027, il 21/12/2026) e i lavori
 * della facciata di Mario Rossi (la F2 da € 250,00 entro il 15/02/2027, sul conto della BCC).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { OGGI_DI_TOBIA, bonificoDeiLavoriAParte, rataDelBonifico } from '@/lib/portale/bonificoDiProva';
import type { Bonifico } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));

const GestioneAParte = (await import('./GestioneAParte.vue')).default;
const monta = (bonifico: Bonifico = bonificoDeiLavoriAParte(), oggi: string | null = null) => mount(GestioneAParte, { props: { bonifico, oggi } });
const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();
const scrivi = vi.fn<(testo: string) => Promise<undefined>>(async () => undefined);

/** I lavori del tetto di Tobia: il conto loro, la rata T1 € 80,00 dell'interno 1C entro il 05/01/2027. */
function lavoriDelTetto(campi: Partial<Bonifico> = {}): Bonifico {
    const t1 = rataDelBonifico({
        chiave: 5091,
        rata_id: 91,
        titolo: 'Rata T1',
        gestione: 'Lavori del tetto 2026',
        gestione_id: 30,
        scadenza: '2027-01-05',
        residuo: 8000,
        da_versare: 8000,
        unita: [{ nome: 'Scala A, interno 1C', residuo: 8000 }],
        interni: ['1C'],
        sigla: 'T1',
    });

    return {
        chiave: 'gestione-30',
        a_parte: true,
        gestione: 'Lavori del tetto 2026',
        conto: { intestatario: 'Condominio via roma – conto lavori', iban: 'IT02 L030 6909 6061 0000 0012 345', banca: 'BPER Banca' },
        entro: '2027-01-05',
        cifra: 8000,
        numero_rate: 1,
        causale: { nome: 'Tobia Cecchino', interni: ['1B', '1C'], sigle_di_serie: ['T1'], testo: 'Tobia Cecchino, int. 1C, rata T1 lavori del tetto 2026' },
        in_verifica: [],
        rate: [t1],
        ...campi,
    };
}

beforeEach(() => {
    scrivi.mockReset();
    scrivi.mockResolvedValue(undefined);
    Object.defineProperty(globalThis.navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
});

describe('GestioneAParte · scena 7, i lavori del tetto', () => {
    test('il nome della gestione con il badge «A parte» (rounded-md) e la frase; sotto, il modulo piccolo', () => {
        const w = monta(lavoriDelTetto(), OGGI_DI_TOBIA);

        expect(w.attributes('data-riquadro')).toBe('a-parte-gestione-30');
        expect(w.find('[data-campo="gestione"]').text()).toBe('Lavori del tetto 2026');
        expect(w.find('[data-badge="a-parte"]').text()).toBe('portale.bonifico.a_parte');
        expect(w.find('[data-badge="a-parte"]').classes()).toContain('rounded-md');
        expect(w.text()).toContain('portale.bonifico.a_parte_testo');
        expect(w.find('[data-modulo]').attributes('data-piccolo')).toBe('si');
        expect(w.find('[data-campo="cifra-importo"]').classes()).toContain('text-[28px]');
        expect(w.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.modulo_gestione {"gestione":"Lavori del tetto 2026"}');
    });

    test('la matrice: «Da versare entro il 05/01/2027 € 80,00», «1 rata, fra 15 giorni», e l\'interno della sua rata solo', () => {
        const matrice = monta(lavoriDelTetto(), OGGI_DI_TOBIA).find('[data-parte="matrice"]');

        expect(matrice.find('[data-campo="etichetta"]').text()).toBe('portale.bonifico.etichetta_entro {"giorno":"05/01/2027"}');
        expect(matrice.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s80,00$/);
        expect(piano(matrice.find('[data-campo="cifra-sotto"]').text())).toBe('portale.bonifico.matrice_rate#1, portale.bonifico.matrice_fra#15');
        expect(matrice.find('[data-campo="nome"]').text()).toBe('Tobia Cecchino');
        expect(matrice.find('[data-campo="interni"]').text()).toBe('portale.bonifico.interni#1 {"interni":"1C"}');
    });

    test('il suo conto, non quello del palazzo: beneficiario, IBAN, importo e causale, e la sua banca nel fondo', () => {
        const w = monta(lavoriDelTetto(), OGGI_DI_TOBIA);

        expect(w.find('[data-valore="beneficiario"]').text()).toBe('Condominio via roma – conto lavori');
        expect(w.find('[data-valore="iban"]').text()).toBe('IT02 L030 6909 6061 0000 0012 345');
        expect(w.find('[data-valore="importo"]').text()).toMatch(/^€\s80,00$/);
        expect(w.find('[data-valore="causale"]').text()).toBe('Tobia Cecchino, int. 1C, rata T1 lavori del tetto 2026');
        expect(piano(w.find('[data-campo="fondo"]').text())).toBe('portale.bonifico.conto_presso {"banca":"BPER Banca"} · portale.come_pagare.causale_aiuto');
    });
});

describe('GestioneAParte · le regole', () => {
    test('«Ho fatto il bonifico» passa la chiave della gestione; è uno solo, alto 30 px', async () => {
        const w = monta();
        const pulsanti = w.findAll('[data-azione="ho-fatto-il-bonifico"]');

        expect(pulsanti).toHaveLength(1);
        expect(pulsanti[0].classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950', 'dark:bg-white']));
        await pulsanti[0].trigger('click');
        expect(w.emitted('bonifico')).toEqual([['gestione-12']]);
    });

    test('«Copia» l\'IBAN e la causale, solo con l\'icona (decisione 1622); «Copiata» solo se la copia riesce', async () => {
        const w = monta();

        expect(w.find('[data-azione="copia-iban"]').text()).toBe('');
        expect(w.find('[data-azione="copia-iban"]').attributes('aria-label')).toBe('portale.bonifico.copia_il_campo {"campo":"portale.come_pagare.iban"}');
        expect(w.find('[data-azione="copia-iban"]').classes()).toContain('size-[26px]');

        await w.find('[data-azione="copia-iban"]').trigger('click');
        await flushPromises();
        expect(scrivi).toHaveBeenLastCalledWith('IT12 A030 6909 6061 0000 0012 345');
        expect(w.find('[data-esito="copiata"]').exists()).toBe(true);

        scrivi.mockRejectedValue(new Error('negato'));
        await w.find('[data-azione="copia-causale"]').trigger('click');
        await flushPromises();
        expect(w.find('[data-esito="copiata"]').exists()).toBe(false);
        expect(w.find('[data-esito="non-copiata"]').exists()).toBe(true);
    });

    test('già segnalata e in verifica: € 0,00, il badge, la frase del bonifico in verifica, niente dati e niente pulsante', () => {
        const b = bonificoDeiLavoriAParte();
        const w = monta({ ...b, cifra: 0, numero_rate: 0, in_verifica: [{ importo: 25000, giorno: '2027-02-10', numero_rate: 1 }], rate: [{ ...b.rate[0], di_serie: false, segnalazione: 'in_verifica' }] });

        expect(w.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s0,00$/);
        expect(w.find('[data-campo="stato"]').text()).toBe('portale.bonifico.in_verifica_badge');
        expect(piano(w.find('[data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.in_verifica {"importo":"€ 250,00","giorno":"10/02"}');
        expect(w.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(w.find('[data-campo="fondo"]').text()).toBe('portale.bonifico.dopo_la_registrazione');
        expect(w.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    });

    test('il credito che ne paga una parte: il conto in chiaro nella matrice', () => {
        const b = bonificoDeiLavoriAParte();
        const w = monta({ ...b, cifra: 15000, rate: [{ ...b.rate[0], dal_credito_ora: 10000, da_versare: 15000 }] });

        expect(w.findAll('[data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 250,00', '− € 100,00']);
        expect(w.find('[data-valore="importo"]').text()).toMatch(/^€\s150,00$/);
    });

    test('Coda 1219: la parte già segnalata si toglie nella matrice, con il giorno del bonifico', () => {
        const b = bonificoDeiLavoriAParte();
        const w = monta({
            ...b,
            cifra: 15000,
            in_verifica: [{ importo: 10000, giorno: '2027-02-10', numero_rate: 1, credito: false, dal_credito: 0, rate: [] }],
            rate: [{ ...b.rate[0], gia_segnalato: 10000, da_versare: 15000 }],
        });

        expect(w.findAll('[data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 250,00', '− € 100,00']);
        expect(w.find('[data-valore="importo"]').text()).toMatch(/^€\s150,00$/);
    });

    test('senza un conto lo dice, e niente «Copia»', () => {
        const w = monta({ ...bonificoDeiLavoriAParte(), conto: null });

        expect(w.find('[data-campo="conto-mancante"]').exists()).toBe(true);
        expect(w.find('[data-azione="copia-iban"]').exists()).toBe(false);
    });

    test('niente viola, indaco o porpora (decisione 1515)', () => {
        expect(monta().html()).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
        expect(monta(lavoriDelTetto(), OGGI_DI_TOBIA).html()).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
    });
});

describe('GestioneAParte · niente da segnalare', () => {
    const t1 = lavoriDelTetto().rate[0];

    test('il credito della gestione copre la sua rata: «Niente bonifico», la frase del credito e niente da copiare', () => {
        const w = monta(lavoriDelTetto({ cifra: 0, numero_rate: 0, rate: [{ ...t1, coperta: true, di_serie: false, segnalabile: false }] }));

        expect(w.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.niente_bonifico');
        expect(w.find('[data-campo="credito"]').text()).toBe('portale.bonifico.credito_copre_a_parte#1 {"rate":"T1"}');
        expect(w.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(w.text()).not.toContain('IT02');
        expect(w.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    });

    test('la sua rata dal portale non si segnala: la cifra resta € 80,00, con «chiedi allo studio»', () => {
        const w = monta(lavoriDelTetto({ cifra: 0, numero_rate: 0, rate: [{ ...t1, chiave: null, di_serie: false, segnalabile: false }] }));

        expect(piano(w.find('[data-campo="cifra-importo"]').text())).toBe('€ 80,00');
        expect(w.find('[data-campo="non-si-segnala"]').text()).toBe('portale.bonifico.solo_fuori#1');
        expect(w.find('[data-gruppo="dati"]').exists()).toBe(false);
    });

    test('la stessa, con € 30,00 di credito sulla gestione: € 50,00, e il conto nella matrice', () => {
        const w = monta(lavoriDelTetto({ cifra: 0, numero_rate: 0, rate: [{ ...t1, chiave: null, di_serie: false, segnalabile: false, dal_credito_ora: 3000, da_versare: 5000 }] }));

        expect(piano(w.find('[data-campo="cifra-importo"]').text())).toBe('€ 50,00');
        expect(w.findAll('[data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 80,00', '− € 30,00']);
    });

    test('segnalata insieme alle rate del palazzo prima di essere «a parte»: in verifica, senza l\'IBAN da copiare, e dice perché', () => {
        const w = monta(lavoriDelTetto({ cifra: 0, numero_rate: 0, in_verifica: [], rate: [{ ...t1, di_serie: false, segnalabile: false, segnalazione: 'in_verifica' }] }));

        expect(w.find('[data-campo="stato"]').text()).toBe('portale.bonifico.in_verifica_badge');
        expect(w.find('[data-campo="bonifico-in-verifica"]').text()).toBe('portale.bonifico.gia_segnalate#1 {"rate":"T1"}');
        expect(w.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(w.text()).not.toContain('IT02');
    });
});
