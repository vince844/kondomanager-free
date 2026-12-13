// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'aggancio della finestra «Una tabella con alcune unità» nella voce nuova (Coda 1016, decisione 1276 (1)): l'ultima riga del menu «Tabella millesimale»,
 * solo per chi può modificare i condomini; la finestra si apre sopra la voce con l'importo scritto; la tabella nata torna scelta e **ciò che era scritto
 * resta**, perché la voce non cambia pagina. `vue-select` e la finestra sono finti: la prova guarda che cosa la voce dà loro e che cosa ne fa.
 *
 * Che cosa non copre: la finestra in sé (`TabellaConAlcuneUnitaDialog.test.ts`) e lo schermo vero.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';

const riletture = vi.hoisted(() => ({ n: 0 }));

vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn() }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
vi.mock('vue-select', () => ({
    default: {
        name: 'VSelectFinto',
        props: ['options', 'modelValue', 'label', 'reduce', 'clearable', 'inputId', 'placeholder', 'selectable', 'loading'],
        emits: ['update:modelValue', 'open'],
        template: '<div class="v-select-finto"><slot name="list-footer" /></div>',
    },
}));
vi.mock('@/composables/useTabelle', () => ({
    useTabelle: () => ({ tabelle: { value: [] }, isLoading: { value: false }, fetchTabelle: vi.fn(async () => { riletture.n++; }) }),
}));
vi.mock('@/composables/useCapitoliConti', () => ({ useCapitoliConti: () => ({ capitoli: { value: [] }, isLoading: { value: false }, fetchCapitoliConti: vi.fn(), reset: vi.fn() }) }));
vi.mock('@/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue', () => ({
    default: {
        name: 'FinestraFinta',
        props: ['open', 'condominioId', 'contesto', 'importoCentesimi'],
        emits: ['update:open', 'creata'],
        template: '<div data-test="finestra-finta" />',
    },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const ModalNuovoConto = (await import('@/components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue')).default;

let finestra: VueWrapper | null = null;

async function monta(puoCreareTabelle: boolean) {
    finestra = mount(ModalNuovoConto, {
        attachTo: document.body,
        props: { show: true, condominioId: 1, esercizioId: 1, pianoContoId: 1, fornitori: [], puoCreareTabelle },
    });
    await flushPromises();
}

const voce = () => document.body.querySelector('[data-testid="tabella-con-alcune-unita"]');
const finta = () => finestra!.findComponent({ name: 'FinestraFinta' });

afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
    riletture.n = 0;
});

describe('«Una tabella con alcune unità» nel menu della voce', () => {
    test('l\'ultima riga del menu c\'è per chi può modificare i condomini, e la finestra non è ancora aperta', async () => {
        await monta(true);

        expect(voce()?.textContent).toContain('Una tabella con alcune unità');
        expect(finta().exists()).toBe(false);
    });

    test('senza il permesso la riga non c\'è', async () => {
        await monta(false);

        expect(voce()).toBeNull();
    });

    test('un clic apre la finestra per la voce, con l\'importo scritto in centesimi', async () => {
        await monta(true);
        (finestra!.vm as any).form.importo = '300,00';
        voce()!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        await flushPromises();

        expect(finta().exists()).toBe(true);
        expect(finta().props('contesto')).toBe('voce');
        expect(finta().props('condominioId')).toBe(1);
        expect(finta().props('importoCentesimi')).toBe(30000);
    });

    test('il fuoco esce dal menu prima che la finestra si apra: alla chiusura il menu non si riapre da solo', async () => {
        await monta(true);
        voce()!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        await flushPromises();

        expect(document.activeElement?.getAttribute('tabindex')).toBe('-1');
        expect(document.activeElement?.textContent).toContain('Tabella millesimale');
    });

    test('la tabella nata torna scelta nella voce, l\'elenco si rilegge e ciò che era scritto resta', async () => {
        await monta(true);
        const modulo = (finestra!.vm as any).form;
        modulo.importo = '300,00';
        modulo.nome = 'Tetto dei box';
        voce()!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        await flushPromises();

        finta().vm.$emit('creata', { id: 55, nome: 'Box A e C', esistente: false });
        await flushPromises();

        expect(modulo.tabella_millesimale_id).toBe(55);
        expect(riletture.n).toBe(1);
        expect(modulo.importo).toBe('300,00');
        expect(modulo.nome).toBe('Tetto dei box');
    });
});
