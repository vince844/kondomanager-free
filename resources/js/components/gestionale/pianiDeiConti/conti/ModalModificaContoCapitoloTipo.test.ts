// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il tipo di un capitolo nella finestra «Modifica voce».
 *
 * Il server rifiuta il cambio di tipo di un capitolo che ha sotto voci del suo tipo (`UpdateContoRequest`, `Beta15CapitoloMistoTest`): la riga ambra
 * lo dice mentre si sceglie, con le parole della bozza. La scelta del tipo si vede quando «È un capitolo» è spento; per un capitolo di entrata con voci
 * di spesa sotto si vede anche col capitolo acceso, perché è da lì che si riporta a «Spesa».
 *
 * Cosa resta scoperto: il server; il tema scuro; la prova a video.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => reactive({ ...dati, errors: {} as Record<string, string>, processing: false, clearErrors: vi.fn(), reset: vi.fn(), put: vi.fn(), post: vi.fn(), transform: vi.fn() }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
vi.mock('vue-select', () => ({ default: { name: 'VSelectFinto', template: '<div />' } }));
vi.mock('@/composables/useCapitoliConti', () => ({
    useCapitoliConti: () => ({ capitoli: { value: [] }, isLoading: { value: false }, fetchCapitoliConti: vi.fn(), reset: vi.fn() }),
}));

const ModalModificaConto = (await import('@/components/gestionale/pianiDeiConti/conti/ModalModificaConto.vue')).default;

let finestra: VueWrapper | null = null;

afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
});

const figlio = (id: number, nome: string, tipo: string) => ({ id, nome, tipo, sottoconti: [], tabelle_millesimali: [] });

const capitolo = (extra: Record<string, unknown> = {}) => ({
    id: 7, nome: 'Capitolo spese generali', tipo: 'spesa', parent_id: null, is_capitolo: false,
    importo: '€ 0,00', importo_raw: 0, budget_originale_raw: 0, speso_raw: 0, tabelle_millesimali: [],
    sottoconti: [figlio(8, 'Ascensore', 'spesa'), figlio(9, 'Caldaia', 'spesa')], ...extra,
});

async function monta(conto: Record<string, unknown>) {
    finestra = mount(ModalModificaConto, {
        attachTo: document.body,
        props: { show: true, conto: conto as never, condominioId: 1, esercizioId: 1, pianoContoId: 1, tabelle: [], fornitori: [] },
    });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 0));
}

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const radio = (id: 'spesa' | 'entrata') => document.querySelector(`input#${id}`) as HTMLInputElement | null;
const scegli = async (id: 'spesa' | 'entrata') => { radio(id)!.click(); await flushPromises(); };
const riga = () => document.querySelector('[data-testid="capitolo-non-cambia-tipo"]') as HTMLElement | null;
const alContrario = () => document.querySelector('[data-testid="capitolo-al-contrario-nella-finestra"]') as HTMLElement | null;

describe('la riga ambra mentre si sceglie il tipo', () => {
    test('scegliendo «Entrata» su un capitolo con voci di spesa lo dice con le parole della bozza', async () => {
        await monta(capitolo());
        expect(riga()).toBeNull();

        await scegli('entrata');

        const t = normalizza(riga()!.textContent);
        expect(t).toContain('Questo capitolo non può diventare «Entrata»');
        expect(t).toContain('Sotto ci sono voci di spesa: Ascensore, Caldaia. Spostale prima fuori dal capitolo, poi cambia il tipo.');
    });

    test('tornando a «Spesa» la riga sparisce', async () => {
        await monta(capitolo());
        await scegli('entrata');
        await scegli('spesa');

        expect(riga()).toBeNull();
    });

    test('con una sola voce al singolare, e per un capitolo di entrata che si porta a «Spesa»', async () => {
        await monta(capitolo({ tipo: 'entrata', is_capitolo: false, sottoconti: [figlio(8, 'Antenna', 'entrata')] }));

        await scegli('spesa');

        const t = normalizza(riga()!.textContent);
        expect(t).toContain('Questo capitolo non può diventare «Spesa (uscita)»');
        expect(t).toContain('Sotto c\'è una voce di entrata: Antenna. Spostala prima fuori dal capitolo, poi cambia il tipo.');
    });

    test('controprova — senza voci del tipo di oggi non compare', async () => {
        await monta(capitolo({ sottoconti: [figlio(8, 'Antenna', 'entrata')] }));
        await scegli('entrata');

        expect(riga()).toBeNull();
    });
});

describe('il capitolo di entrata con voci di spesa', () => {
    const alContrarioChiuso = () => capitolo({ tipo: 'entrata', is_capitolo: true });

    test('la scelta del tipo si vede anche con «È un capitolo» acceso, e dice di scegliere «Spesa»', async () => {
        await monta(alContrarioChiuso());

        expect(radio('spesa')).not.toBeNull();
        expect(radio('entrata')!.checked).toBe(true);
        expect(riga()).toBeNull();
        expect(normalizza(alContrario()!.textContent)).toContain('Sotto ci sono voci di spesa: Ascensore, Caldaia. Scegli «Spesa (uscita)» e salva.');

        await scegli('spesa');

        expect((finestra!.vm as any).form.tipo).toBe('spesa');
        expect(alContrario()).toBeNull();
        expect(riga()).toBeNull();
    });

    test('se ha anche voci di entrata il tipo non si cambia: si spostano le voci di spesa', async () => {
        await monta(capitolo({ tipo: 'entrata', is_capitolo: true, sottoconti: [figlio(8, 'Ascensore', 'spesa'), figlio(9, 'Antenna', 'entrata')] }));

        expect(normalizza(alContrario()!.textContent)).toContain('Ha anche voci di entrata, quindi il tipo non si cambia: sposta fuori dal capitolo le voci di spesa (Ascensore).');

        await scegli('spesa');
        expect(normalizza(riga()!.textContent)).toContain('Sotto c\'è una voce di entrata: Antenna.');
    });

    test('controprova — un capitolo di spesa col capitolo acceso non mostra la scelta del tipo', async () => {
        await monta(capitolo({ is_capitolo: true }));

        expect(radio('spesa')).toBeNull();
        expect(alContrario()).toBeNull();
    });

    test('un errore del server sul tipo si vede anche col capitolo acceso', async () => {
        await monta(alContrarioChiuso());
        (finestra!.vm as any).form.errors = { tipo: 'Il tipo non si cambia.' };
        await flushPromises();

        expect(normalizza(document.body.textContent)).toContain('Il tipo non si cambia.');
    });
});
