// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il biglietto di «Da fare per te» (decisione 1658): `CoseDaFare.vue`, con `BonificoDaFare.vue` (la parte scura) e `RigaDaFare.vue`. Il caso è Tobia
 * Cecchino, con una voce del server: € 96,25 in un bonifico solo, scaduta dal 05/01, e una comunicazione da confermare.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { CosaDaFare } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const CoseDaFare = (await import('./CoseDaFare.vue')).default;

const COME_PAGARE = { etichetta: 'portale.casa.azioni.come_pagare', principale: false, href: '/user/posizione?condominio=6', promemoria: null };
const BONIFICO: CosaDaFare = {
    id: 'bonifico-6-palazzo', tipo: 'rata', palazzo: null, titolo: 'Da versare', testo: 'Rate 1, A1, A2 e A5, in un bonifico solo.', importo: 9625,
    stato: 'scaduta', giorno: '2026-01-05', bonifico: 'palazzo',
    azioni: [COME_PAGARE, { etichetta: 'portale.rate.segnala', principale: true, href: '/user/posizione?condominio=6&bonifico=palazzo', promemoria: null }],
};
const conferma = (n: number): CosaDaFare => ({
    id: `conferma-${n}`, tipo: 'conferma', palazzo: null, titolo: `Avviso ${n}`, testo: 'Lo studio chiede di confermare che l’hai letta.', importo: null,
    stato: 'da_confermare', giorno: null,
    azioni: [{ etichetta: 'portale.casa.azioni.leggi_e_conferma', principale: true, href: `/user/comunicazioni/${n}`, promemoria: null }],
});
const monta = (cose: CosaDaFare[]) => mount(CoseDaFare, { props: { cose } });
const scura = (w: ReturnType<typeof monta>) => w.find('[data-parte="bonifico"]');
const righe = (w: ReturnType<typeof monta>) => w.findAll('[data-parte="righe"] [data-da-fare], [data-parte="altre"] [data-da-fare]').map((r) => r.attributes('data-da-fare'));
const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ');

describe('il biglietto', () => {
    test('il bonifico nella parte scura, con la cifra, lo stato e i suoi due pulsanti; la comunicazione è una riga accanto', () => {
        const w = monta([BONIFICO, conferma(1)]);

        expect(scura(w).classes()).toEqual(expect.arrayContaining(['bg-neutral-900', 'text-white', 'dark:bg-neutral-100', 'dark:text-neutral-950']));
        expect(scura(w).find('[data-campo="titolo"]').text()).toBe('Da versare');
        expect(piano(scura(w).find('[data-campo="importo"]').text())).toBe('€ 96,25');
        expect(scura(w).find('[data-campo="stato"]').text()).toBe('portale.casa.stato.scaduta {"giorno":"05/01"}');
        expect(scura(w).find('[data-campo="testo"]').text()).toBe('Rate 1, A1, A2 e A5, in un bonifico solo.');
        expect(scura(w).findAll('a').map((a) => a.attributes('href'))).toEqual(['/user/posizione?condominio=6', '/user/posizione?condominio=6&bonifico=palazzo']);
        expect(righe(w)).toEqual(['conferma-1']);
        expect(w.find('.grid').classes()).toContain('@min-[600px]:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]');
        expect(w.find('[data-parte="righe"] .bg-primary').exists()).toBe(false);
    });

    test('una parte scaduta e una no: lo spaccato sotto la cifra, al posto di «Da versare entro il 05/01» (decisione 1672)', () => {
        const cecilia: CosaDaFare = {
            ...BONIFICO, palazzo: 'Condominio di prova due', titolo: 'Da versare entro il 05/01', importo: 30000, giorno: '2026-10-05',
            testo: 'Rate 1, 2 e P2, in un bonifico solo.', spaccato: { scaduto: 24000, resto: 6000, entro: '2027-01-05' },
        };
        const frase = 'portale.casa.da_fare.spaccato {"scaduto":"€ 240,00","resto":"€ 60,00","giorno":"05/01"}';
        const conPalazzo = scura(monta([cecilia, conferma(1)]));

        expect(piano(conPalazzo.find('[data-campo="spaccato"]').text())).toBe(frase);
        expect(conPalazzo.find('[data-campo="spaccato"]').element.tagName).toBe('H3');
        expect(conPalazzo.find('[data-campo="titolo"]').exists()).toBe(false);
        expect(conPalazzo.find('[data-campo="palazzo"]').text()).toBe('Condominio di prova due');

        const unPalazzo = scura(monta([{ ...cecilia, palazzo: null }]));
        expect(unPalazzo.find('[data-campo="titolo"]').text()).toBe('portale.casa.da_fare.da_versare');
        expect(piano(unPalazzo.find('[data-campo="spaccato"]').text())).toBe(frase);
        expect(unPalazzo.findAll('h3')).toHaveLength(1);

        expect(scura(monta([{ ...cecilia, spaccato: null }])).find('[data-campo="titolo"]').text()).toBe('Da versare entro il 05/01');
    });

    test('solo il bonifico: la parte scura prende tutta la riga, con i pulsanti a destra, e niente colonne vuote', () => {
        const w = monta([BONIFICO]);

        expect(w.find('[data-parte="righe"]').exists()).toBe(false);
        expect(scura(w).classes()).toContain('@min-[600px]:flex-row');
        expect(w.find('.grid').classes().some((c) => c.includes('grid-cols-['))).toBe(false);
    });

    test('senza niente da versare: solo righe, con la principale nera', () => {
        const w = monta([conferma(1), conferma(2)]);

        expect(scura(w).exists()).toBe(false);
        expect(righe(w)).toEqual(['conferma-1', 'conferma-2']);
        expect(w.findAll('.bg-primary')).toHaveLength(2);
        expect(w.find('.grid').classes().some((c) => c.includes('grid-cols-['))).toBe(false);
    });

    test('con più palazzi il nome sta in cima alla parte scura, e il titolo scende sotto la cifra', () => {
        const w = monta([{ ...BONIFICO, palazzo: 'Condominio dei Tigli', titolo: 'Da versare entro il 31/01', stato: 'da_pagare', giorno: '2026-01-31' }, conferma(1)]);
        const campi = scura(w).findAll('[data-campo]').map((c) => c.attributes('data-campo'));

        expect(campi).toEqual(['palazzo', 'importo', 'titolo', 'testo']);
        expect(scura(w).find('[data-campo="palazzo"]').text()).toBe('Condominio dei Tigli');
    });

    test('un secondo bonifico è una riga, con la sua cifra e tutti e due i pulsanti', () => {
        const w = monta([BONIFICO, { ...BONIFICO, id: 'bonifico-6-gestione-9', testo: 'Riscaldamento, rata 1: si paga a parte.', importo: 5000 }]);
        const riga = w.find('[data-parte="righe"] [data-da-fare="bonifico-6-gestione-9"]');

        expect(w.findAll('[data-parte="bonifico"]')).toHaveLength(1);
        expect(piano(riga.find('[data-campo="importo"]').text())).toBe('€ 50,00');
        expect(riga.findAll('[data-azione-da-fare]')).toHaveLength(2);
    });

    test('con più di tre cose le altre si aprono sotto, fuori dalle colonne perché il nero non si allunghi, e il conto si aggiorna quando ne arriva una di meno', async () => {
        const w = monta([BONIFICO, conferma(1), conferma(2), conferma(3), conferma(4)]);
        const mostra = () => w.find('[data-azione="mostra-tutte"]');

        expect(righe(w)).toEqual(['conferma-1', 'conferma-2']);
        expect(mostra().text()).toBe('portale.casa.da_fare.altre#2');
        await mostra().trigger('click');
        expect(righe(w)).toEqual(['conferma-1', 'conferma-2', 'conferma-3', 'conferma-4']);
        expect(w.findAll('.grid [data-da-fare]')).toHaveLength(3);
        expect(w.findAll('[data-parte="altre"] [data-da-fare]')).toHaveLength(2);
        expect([mostra().text(), mostra().attributes('aria-expanded')]).toEqual(['portale.casa.da_fare.mostra_meno', 'true']);

        await w.setProps({ cose: [BONIFICO, conferma(1), conferma(2)] });
        expect(mostra().exists()).toBe(false);
        expect(righe(w)).toEqual(['conferma-1', 'conferma-2']);
    });

    test('un promemoria premuto nella parte scura o in una riga arriva alla pagina con il suo id', async () => {
        const conPromemoria = (id: string, numero: number): CosaDaFare => ({ ...BONIFICO, id, azioni: [{ etichetta: 'portale.rate.segnala', principale: true, href: null, promemoria: { id: numero } } as never] });
        const w = monta([conPromemoria('a', 11), conPromemoria('b', 22)]);

        for (const pulsante of w.findAll('button[data-azione-da-fare]')) await pulsante.trigger('click');
        expect(w.emitted('promemoria')).toEqual([[11], [22]]);
    });
});
