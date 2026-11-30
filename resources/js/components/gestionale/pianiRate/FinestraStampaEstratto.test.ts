// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Stampa l'estratto conto»: una casella per esercizio con il saldo (di oggi, o alla fine dell'esercizio) e lo stato, già spuntati quelli
 * letti a video, almeno uno resta; nel piede quanti esercizi e il saldo; «Apri il PDF» passa alla pagina gli esercizi scelti, nell'ordine del menu.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./FinestraStampaEstratto.vue')).default;

const ESERCIZI = [
    { id: 6, nome: 'Esercizio 2026', stato: 'aperto' },
    { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' },
];
const SALDI = [
    { id: 6, di_oggi: true, fine: '31/12/2026', chiusura_raw: 0, chiusura: '€ 0,00' },
    { id: 5, di_oggi: false, fine: '31/12/2025', chiusura_raw: 1000, chiusura: '€ 10,00' },
];

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const uno = (testid: string) => document.body.querySelector<HTMLElement>(`[data-testid="${testid}"]`);
const testoDi = (testid: string) => pulito(uno(testid)?.textContent);
const casella = (id: number) => uno(`riga-stampa-${id}`)!.querySelector<HTMLButtonElement>('[role="checkbox"]')!;
const spuntate = () => ESERCIZI.map((e) => casella(e.id).getAttribute('aria-checked'));
const pdf = () => uno('apri-pdf') as HTMLButtonElement;

async function monta(props: Record<string, unknown> = {}) {
    w = mount(Finestra, { attachTo: document.body, props: { open: false, persona: 'Ugo Estratto Esercizi', unita: 'Int. A', esercizi: ESERCIZI, scelti: [6, 5], saldi: SALDI, ...props } });
    await w.setProps({ open: true });
    await flushPromises();
}

describe('la finestra di stampa dell\'estratto', () => {
    test('il titolo, la persona, una casella per esercizio con il saldo e lo stato, già spuntati quelli a video, la riga di aiuto e il piede', async () => {
        await monta();
        expect(testoDi('titolo-finestra')).toBe('Stampa l\'estratto conto');
        expect(testoDi('persona-finestra')).toBe('Ugo Estratto Esercizi · Int. A');
        expect(testoDi('titolo-gruppo')).toBe('Quali esercizi stampare');
        expect(testoDi('riga-stampa-6')).toBe('Esercizio 2026 · saldo a oggi € 0,00 aperto');
        expect(testoDi('riga-stampa-5')).toBe('Esercizio 2025 · saldo al 31/12/2025 € 10,00 chiuso');
        expect(spuntate()).toEqual(['true', 'true']);
        expect(testoDi('aiuto-stampa')).toBe('Sono già spuntati quelli che stai leggendo a video. Il PDF li mette dal più recente, ognuno con il suo saldo iniziale e di chiusura.');
        expect(testoDi('riepilogo-stampa')).toBe('2 esercizi · saldo a oggi € 0,00');
        expect(testoDi('annulla-stampa')).toBe('Annulla');
        expect(pulito(pdf().textContent)).toBe('Apri il PDF');
        expect(pdf().disabled).toBe(false);
        const finestra = uno('finestra-stampa-estratto')!;
        expect(finestra.className).toContain('top-[5vh]');
        expect(finestra.innerHTML).not.toContain('rounded-full');
    });

    test('solo il passato: il piede dice il saldo alla sua fine; l\'ultimo spuntato non si toglie', async () => {
        await monta();
        casella(6).click();
        await flushPromises();
        expect(spuntate()).toEqual(['false', 'true']);
        expect(testoDi('riepilogo-stampa')).toBe('1 esercizio · saldo al 31/12/2025 € 10,00');
        expect(casella(5).disabled).toBe(true);
        casella(5).click();
        await flushPromises();
        expect(spuntate()).toEqual(['false', 'true']);
    });

    test('«Apri il PDF» passa gli esercizi scelti nell\'ordine del menu; «Annulla» chiude', async () => {
        await monta({ scelti: [5] });
        expect(spuntate()).toEqual(['false', 'true']);
        casella(6).click();
        await flushPromises();
        pdf().click();
        await flushPromises();
        expect(w!.emitted('stampa')).toEqual([[[6, 5]]]);
        uno('annulla-stampa')!.click();
        await flushPromises();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('riaperta, torna a quelli a video', async () => {
        await monta({ scelti: [6] });
        casella(5).click();
        await flushPromises();
        expect(spuntate()).toEqual(['true', 'true']);
        await w!.setProps({ open: false });
        await flushPromises();
        await w!.setProps({ open: true });
        await flushPromises();
        expect(spuntate()).toEqual(['true', 'false']);
    });

    // Al telefono «Esercizio 2025» e il saldo non stanno su una riga: il saldo va sotto, e non deve cominciare con il puntino di separazione.
    test('al telefono il saldo va su una riga sua, senza il puntino; da `sm` in su resta accanto, col puntino', async () => {
        await monta();
        const puntino = [...uno('riga-stampa-5')!.querySelectorAll('span')].find((s) => s.textContent === '· ')!;
        expect(puntino.className.split(' ')).toEqual(expect.arrayContaining(['hidden', 'sm:inline']));
        expect(puntino.parentElement!.className.split(' ')).toEqual(expect.arrayContaining(['w-full', 'sm:w-auto']));
    });

    test('mentre i saldi arrivano, un segno nelle righe che li aspettano e nel piede, e «Apri il PDF» è spento', async () => {
        await monta({ scelti: [6], saldi: [SALDI[0]], caricamento: true });
        expect(testoDi('riga-stampa-6')).toBe('Esercizio 2026 · saldo a oggi € 0,00 aperto');
        expect(uno('riga-stampa-5')!.querySelector('[data-testid="saldo-in-arrivo"]')).not.toBeNull();
        expect(uno('riepilogo-stampa')!.querySelector('[data-testid="lavoro-in-corso"]')).not.toBeNull();
        expect(pdf().disabled).toBe(true);
        await w!.setProps({ caricamento: false, saldi: SALDI });
        await flushPromises();
        expect(testoDi('riga-stampa-5')).toBe('Esercizio 2025 · saldo al 31/12/2025 € 10,00 chiuso');
        expect(uno('saldo-in-arrivo')).toBeNull();
        expect(pdf().disabled).toBe(false);
    });

    test('senza esercizi lo dice, e non c\'è niente da stampare', async () => {
        await monta({ esercizi: [], scelti: [], saldi: [] });
        expect(testoDi('nessun-esercizio')).toBe('Il condominio non ha ancora un esercizio: non c\'è niente da stampare.');
        expect(pdf().disabled).toBe(true);
    });
});
