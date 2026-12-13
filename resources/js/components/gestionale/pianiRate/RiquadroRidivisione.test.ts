// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { post: (...a: unknown[]) => post(...a) } }));

import RiquadroRidivisione from './RiquadroRidivisione.vue';
import type { Ridivisione } from '@/lib/gestionale/pianiRate/ridivisione';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const caso: Ridivisione = {
    piano_id: 1, piano: 'Rate 2026', attuale: { id: 1, nome: 'Esercizio 2025', anno: '2025', terminato: true }, nuovo: { id: 2, nome: 'Esercizio 2026', anno: '2026' }, rate: 4,
    capitoli: [{ id: 9, nome: 'Manutenzione', importo: 100000, sottovoci: [
        { id: 10, nome: 'Ascensorino', tabelle: 'Proprietà', oggi: 60000, dopo: 50000 }, { id: 11, nome: 'Cancello', tabelle: 'Scale', oggi: 40000, dopo: 50000 } ] }],
    persone: [{ id: 1, nome: 'Mario Rossi', oggi: 44000, dopo: 40000, per_rata: 10000 }, { id: 2, nome: 'Giulia Verdi', oggi: 56000, dopo: 60000, per_rata: 15000 }],
    totale_oggi: 100000, totale_dopo: 100000, totale_uguale: true, impronta: 'cifre-della-finestra',
};
const stubs = { Dialog: { template: '<div><slot /></div>' }, DialogContent: { template: '<div><slot /></div>' }, DialogHeader: { template: '<div><slot /></div>' },
    DialogTitle: { template: '<div><slot /></div>' }, DialogDescription: { template: '<div><slot /></div>' } };

describe('RiquadroRidivisione', () => {
    it('mostra il riquadro con il titolo e le cifre, e il pulsante chiaro', () => {
        const w = mount(RiquadroRidivisione, { props: { ridivisione: caso, ridividiHref: '/ridividi', euro }, global: { stubs: { Dialog: true, DialogContent: true } } });

        expect(w.get('[data-testid="ridivisione-titolo"]').text()).toBe('Le rate sono tutte nel 2026, ma «Manutenzione» è divisa con il preventivo 2025');
        expect(w.get('[data-testid="ridivisione-cifre"]').text()).toContain('divide € 1000,00 fra Ascensorino € 600,00 e Cancello € 400,00');
        expect(w.get('[data-testid="apri-ridivisione"]').text()).toBe('Ridividi con il preventivo 2026');
    });

    it('il gesto manda la nota e l\'impronta delle cifre mostrate alla rotta, e un solo POST', async () => {
        post.mockClear();
        const w = mount(RiquadroRidivisione, { props: { ridivisione: caso, ridividiHref: '/ridividi', euro }, global: { stubs } });

        await w.get('[data-testid="ridivisione-nota"]').setValue('Approvato');
        await w.get('[data-azione="ridividi"]').trigger('click');

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/ridividi');
        expect(post.mock.calls[0][1]).toEqual({ nota: 'Approvato', impronta: 'cifre-della-finestra' });
        expect(w.get('[data-testid="persone-ridivise"]').text()).toContain('Mario Rossi');
        expect(w.get('[data-testid="ridivisione-riepilogo"]').text()).toBe('2 condòmini cambiano');
    });

    it('decisione 1365: la finestra tiene le cifre di quando si è aperta, anche se la pagina si ricarica sotto, e mostra il rifiuto del server', async () => {
        post.mockClear();
        const w = mount(RiquadroRidivisione, { props: { ridivisione: caso, ridividiHref: '/ridividi', euro }, global: { stubs } });
        await w.get('[data-testid="apri-ridivisione"]').trigger('click');

        // La pagina si ricarica con il preventivo cambiato: Rossi € 440,00 → € 320,00, un'altra impronta.
        const adesso: Ridivisione = { ...caso, impronta: 'cifre-di-adesso',
            persone: [{ ...caso.persone[0], dopo: 32000, per_rata: 8000 }, { ...caso.persone[1], dopo: 68000, per_rata: 17000 }] };
        await w.setProps({ ridivisione: adesso });

        expect(w.get('[data-persona="1"]').text()).toContain('€ 400,00');
        expect(w.get('[data-persona="1"]').text()).not.toContain('€ 320,00');
        await w.get('[data-azione="ridividi"]').trigger('click');
        expect(post.mock.calls[0][1]).toEqual({ nota: null, impronta: 'cifre-della-finestra' });

        const frase = 'Le cifre sono cambiate dopo che hai aperto la finestra: chiudila e riaprila per vedere quelle di adesso.';
        const opzioni = post.mock.calls[0][2] as { onError: (e: Record<string, string>) => void; onFinish: () => void };
        opzioni.onError({ impronta: frase });
        opzioni.onFinish();
        await w.vm.$nextTick();
        expect(w.get('[data-testid="ridivisione-errore"]').text()).toBe(frase);
    });
});
