// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il modulo «Nuova voce» e il rifiuto del tipo sotto il capitolo: una voce di entrata sotto un capitolo di spesa (o il contrario) si rifiuta nel
 * salvataggio, con la frase sul campo `tipo` (`CreateContoRequest`, `BloccoDellaVoce::rifiutoDelTipoSottoIlCapitolo`, `Beta15CapitoloMistoTest`).
 * La frase si vede sotto il tipo, e il modulo tiene acceso «È un sotto-conto» con il capitolo scelto: l'amministratore cambia il tipo o il capitolo
 * e salva di nuovo.
 *
 * Cosa resta scoperto: il server (il test Pest citato).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive, ref } from 'vue';

const FRASE = 'Una voce di entrata va sotto un capitolo di entrata, e «Proventi» è un capitolo di spesa: cambia il tipo del capitolo in «Entrata» con «Modifica» dalla sua scheda, o crea la voce fuori dal capitolo.';
const errori = ref<Record<string, string>>({ tipo: FRASE });
let modulo: Record<string, any> = {};

vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        const form = reactive({
            ...dati, errors: {} as Record<string, string>, processing: false, clearErrors: vi.fn(), reset: vi.fn(),
            post: (_url: string, opzioni: { onError?: (e: Record<string, string>) => void }) => {
                form.errors = { ...errori.value };
                opzioni.onError?.(form.errors);
            },
        });
        modulo = form;

        return form;
    },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
vi.mock('vue-select', () => ({ default: { name: 'VSelectFinto', props: ['options', 'selectable'], template: '<div class="vselect-finto" />' } }));
vi.mock('@/composables/useTabelle', () => ({ useTabelle: () => ({ tabelle: { value: [] }, isLoading: { value: false }, fetchTabelle: vi.fn() }) }));
vi.mock('@/composables/useCapitoliConti', () => ({ useCapitoliConti: () => ({ capitoli: ref([{ id: 3, nome: 'Proventi', blocco: null }]), isLoading: { value: false }, fetchCapitoliConti: vi.fn(), reset: vi.fn() }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
vi.spyOn(console, 'error').mockImplementation(() => {});

const ModalNuovoConto = (await import('@/components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue')).default;

let finestra: VueWrapper | null = null;
afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
});

async function salvaSottoIlCapitolo() {
    finestra = mount(ModalNuovoConto, { attachTo: document.body, props: { show: true, condominioId: 1, esercizioId: 1, pianoContoId: 1, fornitori: [] } });
    await flushPromises();
    (document.body.querySelector('#isSottoConto') as HTMLButtonElement).click();
    await flushPromises();
    document.body.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await flushPromises();
}

const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const sottoContoAcceso = () => document.body.querySelector('#isSottoConto')?.getAttribute('data-state') === 'checked';

describe('il rifiuto del tipo sotto il capitolo', () => {
    test('la frase del server sul tipo si vede nel modulo, e «È un sotto-conto» resta acceso con l\'elenco dei capitoli', async () => {
        errori.value = { tipo: FRASE };
        await salvaSottoIlCapitolo();

        expect(testo()).toContain(FRASE);
        expect(sottoContoAcceso()).toBe(true);
        expect(testo()).toContain('Capitolo padre');
    });

});

/**
 * Un rifiuto su qualunque campo lascia la finestra com'è. Prima spegneva «È un sotto-conto» e il capitolo spariva: il secondo «Salva» creava la voce fuori
 * dal capitolo. E la somma delle percentuali, che arriva su `percentuale_proprietario`, non aveva un posto: «Salva» sembrava non fare niente.
 */
describe('dopo un rifiuto la finestra resta com\'è, e dice perché', () => {
    test.each([
        ['il nome', { nome: 'Il nome è obbligatorio.' }],
        ['la somma delle percentuali', { percentuale_proprietario: 'La somma delle percentuali deve essere 100%' }],
        ['una percentuale sola', { percentuale_usufruttuario: 'La percentuale usufruttuario è obbligatoria' }],
        ['il fornitore', { default_fornitore_id: 'Il fornitore scelto non è valido.' }],
        ['la natura', { tipo_spesa: 'La natura scelta non è valida.' }],
        ['gli interruttori', { isCapitolo: 'Una voce non può essere contemporaneamente un capitolo e un sotto-conto' }],
    ])('%s: il motivo si legge, e «È un sotto-conto» resta acceso con il suo capitolo', async (_nome, rifiuto) => {
        errori.value = rifiuto as Record<string, string>;
        await salvaSottoIlCapitolo();

        expect(testo()).toContain(Object.values(rifiuto)[0]);
        expect(sottoContoAcceso()).toBe(true);
        expect(testo()).toContain('Capitolo padre');
        expect(modulo.isSottoConto).toBe(true);
    });

    test('«Annulla» spegne gli interruttori insieme al modulo: riaperta, la finestra riparte da zero', async () => {
        errori.value = { nome: 'Il nome è obbligatorio.' };
        await salvaSottoIlCapitolo();
        [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Annulla')!.click();
        await flushPromises();

        expect(finestra!.emitted('update:show')?.at(-1)).toEqual([false]);
        expect(sottoContoAcceso()).toBe(false);
        expect(modulo.isSottoConto).toBe(false);
        expect(modulo.clearErrors).toHaveBeenCalledWith();
    });
});
