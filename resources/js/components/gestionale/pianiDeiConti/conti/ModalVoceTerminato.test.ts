// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina del piano dei conti di un esercizio terminato (C4, decisioni 1138 e 1140; 1.13.0-beta.2): il caso è Pulizie a € 1.200,00 nel
 * 2026 terminato.
 * - «Modifica voce»: il campo dell'importo è spento con la frase del server sotto, e «capitolo di spesa» è spento (una voce non diventa capitolo); un
 *   capitolo può tornare voce. Nell'in corso (frase null) il campo si scrive e l'interruttore si muove come prima.
 * - «Nuova voce»: il campo è spento a 0,00 e dice che la voce nasce a € 0,00, con la stessa frase; il salvataggio manda 0,00.
 *
 * Che cosa non copre: il rifiuto del server, che resta (`tests/Feature/Gestionale/Beta2_113FotografiaDelPreventivoTest.php`), e la prop della pagina
 * (`tests/Feature/Gestionale/Beta2_113ImportoFermoNellaPaginaTest.php`).
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive, ref } from 'vue';

const inviati = vi.hoisted(() => ({ post: [] as Record<string, unknown>[] }));

vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        const f: Record<string, unknown> = reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn(), reset: vi.fn(), put: vi.fn(), transform: vi.fn() });
        f.post = vi.fn(() => inviati.post.push({ importo: f.importo }));
        return f;
    },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
vi.mock('vue-select', () => ({ default: { name: 'VSelectFinto', props: ['options', 'disabled', 'selectable', 'modelValue'], template: '<div class="vselect-finto" />' } }));
vi.mock('@/composables/useTabelle', () => ({ useTabelle: () => ({ tabelle: { value: [] }, isLoading: { value: false }, fetchTabelle: vi.fn() }) }));
vi.mock('@/composables/useCapitoliConti', () => ({
    useCapitoliConti: () => ({ capitoli: ref([]), isLoading: { value: false }, fetchCapitoliConti: vi.fn(), reset: vi.fn() }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const ModalModificaConto = (await import('./ModalModificaConto.vue')).default;
const ModalNuovoConto = (await import('./ModalNuovoConto.vue')).default;

const FRASE = 'Il preventivo dell\'esercizio «Esercizio 2026», terminato, è fermato all\'apertura del 2027: lo cambia solo la rata integrativa di una fattura del 2026. '
    + 'L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.';
const PULIZIE = { id: 7, nome: 'Pulizie', tipo: 'spesa', parent_id: null, is_capitolo: false, importo: '€ 1.200,00', importo_raw: 120000, budget_originale_raw: 120000,
    speso_raw: 0, impegnato: 0, tabelle_millesimali: [], sottoconti: [] };

let finestra: VueWrapper | null = null;

async function modifica(conto: Record<string, unknown>, importoFermo: string | null) {
    finestra = mount(ModalModificaConto, { attachTo: document.body,
        props: { show: true, conto: conto as never, condominioId: 1, esercizioId: 1, pianoContoId: 1, tabelle: [], fornitori: [], importoFermo } });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 0));
}

const campo = (selettore: string) => document.querySelector(selettore) as HTMLInputElement | HTMLButtonElement;
const testo = () => (document.body.textContent ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ');

beforeEach(() => {
    document.body.innerHTML = '';
    inviati.post = [];
});

afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
});

describe('«Modifica voce» dalla pagina del terminato', () => {
    test('Pulizie € 1.200,00: l\'importo è spento con la frase sotto, e la voce non diventa capitolo', async () => {
        await modifica(PULIZIE, FRASE);

        expect(campo('#importo').disabled).toBe(true);
        expect(document.querySelector('[data-testid="importo-fermo"]')!.textContent!.trim()).toBe(FRASE);
        expect(campo('#editIsCapitolo').disabled).toBe(true);
    });

    test('un capitolo può tornare voce: l\'interruttore resta acceso', async () => {
        await modifica({ ...PULIZIE, is_capitolo: true, importo: '€ 0,00', importo_raw: 0, budget_originale_raw: 0 }, FRASE);

        expect(campo('#editIsCapitolo').disabled).toBe(false);
    });

    test('controprova, nell\'in corso: il campo si scrive, l\'interruttore si muove, nessuna frase', async () => {
        await modifica(PULIZIE, null);

        expect(campo('#importo').disabled).toBe(false);
        expect(campo('#editIsCapitolo').disabled).toBe(false);
        expect(document.querySelector('[data-testid="importo-fermo"]')).toBeNull();
        expect(testo()).not.toContain('è fermato all\'apertura');
    });
});

describe('«Nuova voce» dalla pagina del terminato', () => {
    test('il campo è spento a 0,00, dice che la voce nasce a € 0,00, e il salvataggio manda 0,00', async () => {
        finestra = mount(ModalNuovoConto, { attachTo: document.body, props: { show: true, condominioId: 1, esercizioId: 1, pianoContoId: 1, fornitori: [], importoFermo: FRASE } });
        await flushPromises();

        expect(campo('#importo').disabled).toBe(true);
        expect(document.querySelector('[data-testid="importo-fermo"]')!.textContent!.trim()).toBe('La voce nasce a € 0,00. ' + FRASE);
        (finestra.vm as unknown as { form: { importo: string } }).form.importo = '400,00';
        (document.querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
        await flushPromises();
        expect(inviati.post).toEqual([{ importo: '0,00' }]);
    });

    test('controprova, nell\'in corso: il campo si scrive, e la riga del segno resta', async () => {
        finestra = mount(ModalNuovoConto, { attachTo: document.body, props: { show: true, condominioId: 1, esercizioId: 1, pianoContoId: 1, fornitori: [] } });
        await flushPromises();

        expect(campo('#importo').disabled).toBe(false);
        expect(document.querySelector('[data-testid="importo-fermo"]')).toBeNull();
        expect(testo()).toContain('Si scrive senza il segno: lo decide il tipo della voce.');
    });
});
