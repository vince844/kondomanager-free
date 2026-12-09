// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Inquilino senza rate»: con «Due importi» il primo campo ha il simbolo dell'euro, come il secondo; prima di salvare, la riga che dice
 * di chi cambia anche la proposta.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', () => ({ router: { post: vi.fn() } }));

const Finestra = (await import('./InquilinoSenzaRate.vue')).default;

const nora = {
    gestione_id: 7, immobile_id: 12, inquilino_id: 8, inquilino: 'Nora', a_chi: 'Bianchi', parte: 19055, giorni: 184, scelta: 'proprietario_rimborsa',
    salvata: false, importo_inquilino: 0, importo_salvato: null, nota: null, chiuso: false, base_a_chi: -13055, frase: '',
    altre_non_salvate: [{ nome: 'Luca', scelta: 'proprietario_rimborsa' }, { nome: 'Mara', scelta: 'proprietario_rimborsa' }],
};

let w: VueWrapper | null = null;
const monta = () => {
    const slot = { template: '<div><slot /></div>' };
    w = mount(Finestra, { props: { riga: nora as any, unita: 'Int. U2', url: '/x' },
        global: { stubs: { Dialog: slot, DialogContent: slot, DialogHeader: slot, DialogTitle: slot, DialogDescription: slot } } });

    return w;
};
const testo = (s: string) => s.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
const scegli = async (p: VueWrapper, valore: string) => {
    await p.find(`input[type="radio"][value="${valore}"]`).trigger('change');
    await nextTick();
};
afterEach(() => { w?.unmount(); w = null; });

describe('la finestra dell\'inquilino senza rate', () => {
    test('con «Due importi» il primo campo ha «€» davanti', async () => {
        const p = monta();
        await scegli(p, 'due_importi');
        const campo = p.find('[data-testid="importo-inquilino"]');
        expect(campo.exists()).toBe(true);
        expect(testo(campo.element.parentElement!.outerHTML)).toBe('€');
    });

    test('prima di salvare dice di chi cambia anche la proposta, solo quando cambia', async () => {
        const p = monta();
        expect(p.find('[data-testid="cambia-la-proposta"]').exists()).toBe(false);
        await scegli(p, 'inquilino');
        expect(testo(p.find('[data-testid="cambia-la-proposta"]').html())).toBe('Cambia anche la proposta di Luca e Mara.');
        await scegli(p, 'due_importi');
        expect(p.find('[data-testid="cambia-la-proposta"]').exists()).toBe(false);
    });

    test('decisione 1139 — in un esercizio chiuso la finestra dice l\'esercizio e il suo stato, con la frase del server, e non salva', async () => {
        const frase = 'L\'esercizio «Esercizio 2026», bloccato, non cambia più: la scelta per l\'inquilino senza rate si legge e non si cambia.';
        const slot = { template: '<div><slot /></div>' };
        w = mount(Finestra, { props: { riga: { ...nora, chiuso: true, frase_chiusa: frase } as any, unita: 'Int. U2', url: '/x' },
            global: { stubs: { Dialog: slot, DialogContent: slot, DialogHeader: slot, DialogTitle: slot, DialogDescription: slot } } });
        expect(testo(w.html())).toContain(frase);
        expect(testo(w.html())).not.toContain('L\'esercizio è chiuso');
        expect((w.find('[data-testid="salva-senza-rate"]').element as HTMLButtonElement).disabled).toBe(true);
    });

    test('con la parte a credito la frase e il secondo campo dicono del credito (Coda 865)', async () => {
        const slot = { template: '<div><slot /></div>' };
        w = mount(Finestra, { props: { riga: { ...nora, parte: -19055 } as any, unita: 'Int. U2', url: '/x' },
            global: { stubs: { Dialog: slot, DialogContent: slot, DialogHeader: slot, DialogTitle: slot, DialogDescription: slot } } });
        expect(testo(w.find('[data-testid="frase-della-scelta"]').html())).toBe('Il credito va a Bianchi, che lo dà a Nora.');
        await scegli(w, 'due_importi');
        expect(testo(w.find('[data-testid="frase-della-scelta"]').html())).toBe('Scrivi quanto del credito va a Nora; il resto a Bianchi, che glielo dà.');
        expect(w.text()).toContain('A Bianchi, che glielo dà');
        expect(w.text()).not.toContain('che lo rimborsa');
    });
});
