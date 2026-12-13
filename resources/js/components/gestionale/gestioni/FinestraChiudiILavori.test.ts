// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Chiudi i lavori» e «Riapri i lavori» (Coda 1037, decisione 1348): la finestra chiede il giorno, legge dal server le cifre del conguaglio con quel giorno
 * e le dice prima del clic, con il rendiconto in cui va; un giorno che non si può lo dice il rifiuto, e il pulsante resta spento. «Riapri» dice il conguaglio
 * che non si propone più.
 *
 * Che cosa non copre: le cifre e i rifiuti, che calcola il server (`Beta3_113LavoriInCorsoTest`); il calendario di `CampoGiorno`, qui un campo finto.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axiosGet = vi.fn();
const post = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({ ...(await importOriginal<typeof import('@inertiajs/vue3')>()), router: { post: (...a: unknown[]) => post(...a) } }));
vi.mock('@/components/CampoGiorno.vue', () => ({ default: { props: ['modelValue', 'min', 'max'], emits: ['update:modelValue'],
    template: '<input :value="modelValue" :data-min="min" :data-max="max" @input="$emit(\'update:modelValue\', $event.target.value)" />' } }));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, number>) => `/${nome}/${p.condominio}/${p.esercizio}/${p.gestione}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Chiudi = (await import('./FinestraChiudiILavori.vue')).default;
const Riapri = (await import('./FinestraRiapriILavori.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; axiosGet.mockReset(); post.mockReset(); document.body.innerHTML = ''; });
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel);
const testo = (sel: string) => (q(sel)?.textContent ?? '').replace(/\s+/g, ' ').trim();
const cifre = { spesi: 6500000, chiesti: 6000000, conguaglio: 500000, versano: 2, a_credito: 0, non_disponibili: 0, non_calcolabile: null };

async function scegli(giorno: string) {
    const c = q<HTMLInputElement>('[data-testid="chiudi-lavori-giorno"]')!;
    c.value = giorno;
    c.dispatchEvent(new Event('input'));
    await flushPromises();
}

describe('«Chiudi i lavori»', () => {
    test('aperta, senza il giorno: il nome e l\'inizio, nessuna cifra, il pulsante spento; il giorno ha come limiti l\'inizio e oggi', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null } });
        w = mount(Chiudi, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7 } });
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledWith('/gestionale.esercizi.gestioni.lavori/3/9/7', { params: { giorno: '' } });
        expect(q('[data-test="chiudi-lavori-finestra"]')!.textContent).toContain('Chiudi i lavori · Facciata 2026');
        expect(q('[data-test="chiudi-lavori-finestra"]')!.textContent).toContain('In corso dal 01/03/2026.');
        expect(q('[data-test="chiudi-lavori-cifre"]')).toBeNull();
        expect(q('[data-test="chiudi-lavori-rifiuto"]')).toBeNull();
        expect(q<HTMLButtonElement>('[data-test="chiudi-lavori-conferma"]')!.disabled).toBe(true);
        expect(q('[data-testid="chiudi-lavori-giorno"]')!.getAttribute('data-min')).toBe('2026-03-01');
        expect(q('[data-testid="chiudi-lavori-giorno"]')!.getAttribute('data-max')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    });

    test('con il giorno: le cifre, chi versa, l\'avviso della fattura, il rendiconto nel piede; il clic manda il giorno', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null } });
        w = mount(Chiudi, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7, nome: 'Facciata 2026' } });
        await flushPromises();
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null, rendiconto: '2027', cifre,
            avvisi: ['1 fattura dei lavori è ancora da pagare, € 25.000,00 di Edil Rossi: il conguaglio la conta lo stesso, perché è una spesa dei lavori.'] } });
        await scegli('2027-02-15');
        expect(axiosGet).toHaveBeenLastCalledWith('/gestionale.esercizi.gestioni.lavori/3/9/7', { params: { giorno: '2027-02-15' } });
        const voci = [...document.body.querySelectorAll('[data-test="chiudi-lavori-cifre"] dl > div')].map((d) => `${d.querySelector('dt')!.textContent} ${d.querySelector('dd')!.textContent}`.replace(/\s/g, ' '));
        expect(voci).toEqual(['Spesi € 65.000,00', 'Chiesti con le rate € 60.000,00', 'Da versare € 5.000,00']);
        expect(testo('[data-test="chiudi-lavori-persone"]')).toBe('2 condòmini versano, nessuno ha un credito. Le cifre per persona sono nella scheda del rendiconto 2027.');
        expect(testo('[data-test="chiudi-lavori-avviso"]')).toContain('Edil Rossi');
        expect(testo('[data-test="chiudi-lavori-piede"]')).toBe('Il conguaglio va nel rendiconto 2027.');

        const conferma = q<HTMLButtonElement>('[data-test="chiudi-lavori-conferma"]')!;
        expect(conferma.disabled).toBe(false);
        conferma.click();
        expect(post).toHaveBeenCalledWith('/gestionale.esercizi.gestioni.chiudi-i-lavori/3/9/7', { data_fine: '2027-02-15' }, expect.objectContaining({ preserveScroll: true }));
        // Dopo il clic: il messaggio di successo chiude la finestra.
        post.mock.calls[0][2].onSuccess({ props: { flash: { message: { type: 'success', message: 'I lavori di «Facciata 2026» sono chiusi…' } } } });
        expect(w.emitted('update:open')!.at(-1)).toEqual([false]);
    });

    test('un acconto rimasto nella gestione: il riquadro ha il titolo e la frase, accanto agli avvisi di sempre e senza cambiarli', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null } });
        w = mount(Chiudi, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7, nome: 'Facciata 2026' } });
        await flushPromises();
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null, rendiconto: '2027', cifre: null, avvisi: ['Un avviso di sempre.'],
            acconti: [{ titolo: 'Un acconto dove non ci sono quote', frase: 'Mario Bianchi ha € 80,00 nella gestione Facciata, dove non ha millesimi. Chiudere i lavori non lo tocca: lo sposti o lo rimborsi dalla dashboard, e se resta lo decidi in «Approva il 2027».' }] } });
        await scegli('2027-02-15');
        const riquadro = q('[data-test="chiudi-lavori-acconto"]')!;

        expect(riquadro.querySelector('b')!.textContent).toBe('Un acconto dove non ci sono quote');
        expect(riquadro.textContent).toContain('Mario Bianchi ha € 80,00 nella gestione Facciata');
        expect(riquadro.textContent).toContain('«Approva il 2027»');
        expect(riquadro.className).toContain('dark:bg-amber-950/30');
        expect(testo('[data-test="chiudi-lavori-avviso"]')).toBe('Un avviso di sempre.');
    });

    test('un giorno che non si può: il rifiuto del server, nessuna cifra, il pulsante spento', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null } });
        w = mount(Chiudi, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7 } });
        await flushPromises();
        const frase = 'Il rendiconto 2026 è approvato con «Facciata 2026» in corso: la fine va dopo il 31/12/2026, e il conguaglio si fa in quell\'anno. Il giorno vero scrivilo nelle note.';
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: frase } });
        await scegli('2026-12-15');
        expect(testo('[data-test="chiudi-lavori-rifiuto"]')).toBe(frase);
        expect(q('[data-test="chiudi-lavori-cifre"]')).toBeNull();
        expect(q<HTMLButtonElement>('[data-test="chiudi-lavori-conferma"]')!.disabled).toBe(true);
        expect(testo('[data-test="chiudi-lavori-piede"]')).toBe('');
    });

    test('un rifiuto arrivato al clic resta nella finestra', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null } });
        w = mount(Chiudi, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7 } });
        await flushPromises();
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', dal: '2026-03-01', rifiuto: null, rendiconto: '2027', cifre, avvisi: [] } });
        await scegli('2027-02-15');
        q<HTMLButtonElement>('[data-test="chiudi-lavori-conferma"]')!.click();
        post.mock.calls[0][2].onSuccess({ props: { flash: { message: { type: 'error', message: 'L\'esercizio 2027 è approvato: le sue gestioni non cambiano.' } } } });
        await flushPromises();
        expect(testo('[data-test="chiudi-lavori-rifiuto"]')).toBe('L\'esercizio 2027 è approvato: le sue gestioni non cambiano.');
        expect(w.emitted('update:open')).toBeUndefined();
    });
});

describe('«Riapri i lavori»', () => {
    test('dice il conguaglio che non si propone più e quando erano finiti; il clic chiama la rotta', async () => {
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', fine: '2027-02-15', rifiuto: null, rendiconto: '2027', cifre, avvisi: [] } });
        w = mount(Riapri, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7 } });
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledWith('/gestionale.esercizi.gestioni.lavori/3/9/7', { params: { riapri: 1 } });
        expect(testo('[data-test="riapri-lavori-testo"]'))
            .toBe('I lavori tornano in corso e la fine si toglie. Il conguaglio di € 5.000,00 nel rendiconto 2027 non si propone più, finché non li chiudi di nuovo.');
        expect(q('[data-test="riapri-lavori-finestra"]')!.textContent).toContain('Finiti il 15/02/2027');
        q<HTMLButtonElement>('[data-test="riapri-lavori-conferma"]')!.click();
        expect(post).toHaveBeenCalledWith('/gestionale.esercizi.gestioni.riapri-i-lavori/3/9/7', {}, expect.objectContaining({ preserveScroll: true }));
    });

    test('con l\'anno della fine approvato: il rifiuto e il pulsante spento', async () => {
        const frase = '«Facciata 2026» è già conguagliata nel rendiconto 2027, che è approvato: la fine resta il 15/02/2027. Le spese scritte dopo la fine si conguagliano nel loro anno.';
        axiosGet.mockResolvedValueOnce({ data: { nome: 'Facciata 2026', fine: '2027-02-15', rifiuto: frase } });
        w = mount(Riapri, { attachTo: document.body, props: { open: true, condominioId: 3, esercizioId: 9, gestioneId: 7 } });
        await flushPromises();
        expect(testo('[data-test="riapri-lavori-rifiuto"]')).toBe(frase);
        expect(q('[data-test="riapri-lavori-testo"]')).toBeNull();
        expect(q<HTMLButtonElement>('[data-test="riapri-lavori-conferma"]')!.disabled).toBe(true);
    });
});
