// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il rifiuto del codice già usato nelle due finestre della voce (`CreateContoRequest`, `UpdateContoRequest`, `CodiceDellaVoce::rifiuto`).
 *
 * La frase sta sotto il campo «Codice», che si segna come errato; cambiando il codice sparisce. Nella finestra nuova il rifiuto del codice lascia le
 * scelte fatte (capitolo, sotto-conto): si cambia il codice e si salva di nuovo la stessa voce.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive, ref } from 'vue';

const FRASE = 'Codice già usato da «Pulizia e manutenzione scale».';

vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        const form = reactive({
            ...dati, errors: {} as Record<string, string>, processing: false, reset: vi.fn(),
            clearErrors: (...campi: string[]) => campi.forEach((c) => delete form.errors[c]),
            transform: () => form,
            post: (_url: string, opzioni: { onError?: (e: Record<string, string>) => void }) => {
                form.errors = { codice: FRASE };
                opzioni.onError?.(form.errors);
            },
            put: (_url: string, opzioni: { onError?: (e: Record<string, string>) => void }) => {
                form.errors = { codice: FRASE };
                opzioni.onError?.(form.errors);
            },
        });
        return form;
    },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
vi.mock('vue-select', () => ({ default: { name: 'VSelectFinto', template: '<div class="vselect-finto" />' } }));
vi.mock('@/composables/useTabelle', () => ({ useTabelle: () => ({ tabelle: { value: [] }, isLoading: { value: false }, fetchTabelle: vi.fn() }) }));
vi.mock('@/composables/useCapitoliConti', () => ({ useCapitoliConti: () => ({ capitoli: ref([]), isLoading: { value: false }, fetchCapitoliConti: vi.fn(), reset: vi.fn() }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
vi.spyOn(console, 'error').mockImplementation(() => {});

const ModalNuovoConto = (await import('@/components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue')).default;
const ModalModificaConto = (await import('@/components/gestionale/pianiDeiConti/conti/ModalModificaConto.vue')).default;

let finestra: VueWrapper | null = null;
afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
});

const campoCodice = () => document.body.querySelector('input#codice') as HTMLInputElement;
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const acceso = (id: string) => document.body.querySelector(id)?.getAttribute('data-state') === 'checked';

async function invia() {
    document.body.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await flushPromises();
}

async function scriviCodice(valore: string) {
    campoCodice().value = valore;
    campoCodice().dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
}

const voce = {
    id: 7, nome: 'Pulizia scale voce singola', codice: 'PU.2', tipo: 'spesa', parent_id: null, is_capitolo: false,
    importo: '€ 2.000,00', importo_raw: 200000, budget_originale_raw: 200000, speso_raw: 0, tabelle_millesimali: [], sottoconti: [],
};

async function montaNuova() {
    finestra = mount(ModalNuovoConto, { attachTo: document.body, props: { show: true, condominioId: 1, esercizioId: 1, pianoContoId: 1, fornitori: [] } });
    await flushPromises();
}

async function montaModifica() {
    finestra = mount(ModalModificaConto, { attachTo: document.body, props: { show: true, conto: voce as never, condominioId: 1, esercizioId: 1, pianoContoId: 1, tabelle: [], fornitori: [] } });
    await flushPromises();
}

describe.each([
    ['«Nuova voce»', montaNuova],
    ['«Modifica voce»', montaModifica],
])('il codice già usato nella finestra %s', (_nome, monta) => {
    test('la frase sta sotto i due campi, su una riga sola; il campo «Codice» si segna errato e cambiandolo la frase sparisce', async () => {
        await monta();
        expect(campoCodice().getAttribute('aria-invalid')).toBeNull();

        await scriviCodice('PU.10');
        await invia();

        // Nella stessa colonna del campo.
        const riga = document.body.querySelector('[data-errore-codice]') as HTMLElement;
        expect(riga.textContent).toContain(FRASE);
        expect(riga.className).toContain('col-span-4');
        expect(riga.querySelector('span')!.className).toContain('truncate');
        expect(campoCodice().getAttribute('aria-invalid')).toBe('true');
        expect(campoCodice().value).toBe('PU.10');

        await scriviCodice('PU.11');

        expect(testo()).not.toContain(FRASE);
        expect(campoCodice().getAttribute('aria-invalid')).toBeNull();
    });
});

describe('«Nuova voce» dopo il rifiuto del codice', () => {
    test('«È un capitolo» resta acceso', async () => {
        await montaNuova();
        (document.body.querySelector('#isCapitolo') as HTMLButtonElement).click();
        await flushPromises();

        await invia();

        expect(acceso('#isCapitolo')).toBe(true);
    });

    test('«È un sotto-conto» resta acceso', async () => {
        await montaNuova();
        (document.body.querySelector('#isSottoConto') as HTMLButtonElement).click();
        await flushPromises();

        await invia();

        expect(acceso('#isSottoConto')).toBe(true);
    });
});
