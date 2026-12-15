// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La gestione che la pagina della fattura propone e la spunta «Debito esercizio precedente», con l'anno a cavallo.
 *
 * Via Roma: esercizio 2026 (01/01–31/12/2026), «Gestione ordinaria» 01/01–31/12/2026 fatta con il condominio e «Ordinaria 2025/26» 01/11/2025–31/10/2026
 * fatta dall'amministratore. La fattura delle pulizie del 15/11/2025, € 300,00, è una spesa della 2025/26: la pagina la propone, e la spunta non si mette
 * da sola (prima guardava l'inizio dell'esercizio e la fattura finiva sul Fondo passate gestioni, togliendo € 300,00 dal consuntivo della voce). Con la
 * data dentro tutte e due la pagina non sceglie: chiede.
 *
 * La pagina è quella vera, con `useForm` vero e il menu vero (la scelta dell'amministratore è il suo `update:modelValue`).
 *
 * Cosa resta scoperto: il server, che prende la spunta così com'è (la regola della gestione dell'esercizio è in `FatturaGestioneDellEsercizioTest.php`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const originale = await importOriginal<typeof import('@inertiajs/vue3')>();

    return {
        ...originale,
        Head: { template: '<span />' },
        usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
        useForm: ((...args: unknown[]) => {
            const form = (originale.useForm as (...a: unknown[]) => Record<string, unknown>)(...args);
            form.post = () => undefined;

            return form;
        }) as unknown as typeof originale.useForm,
    };
});

import vSelect from 'vue-select';
import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" />' },
};

const ESERCIZIO_2026 = { id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' };
const ORDINARIA_2026 = { id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41], data_inizio: '2026-01-01', data_fine: '2026-12-31' };
const ORDINARIA_2025_26 = { id: 36, nome: 'Ordinaria 2025/26', tipo: 'ordinaria', esercizio_ids: [41], data_inizio: '2025-11-01', data_fine: '2026-10-31' };

function monta(gestioni: Record<string, unknown>[], esercizio = ESERCIZIO_2026, esercizi = [ESERCIZIO_2026]) {
    return mount(FatturaRegisterNew, {
        props: {
            condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
            esercizio, esercizi, gestioni,
            fornitori: [
                { id: 10, ragione_sociale: 'Pulizie Srl', soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 },
                { id: 11, ragione_sociale: 'Idraulica Srl', soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 },
            ],
            conti: [], banche: [], immobili: [], debiti_patrimoniali: [], fatture_pregresse_registrate: [],
            fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
}

/** Il menu della gestione: quello con le gestioni fra le opzioni. */
const menuGestione = (w: VueWrapper) => w.findAllComponents(vSelect as any)
    .find(c => (c.props('options') as any[] | undefined)?.some(o => o && o.tipo === 'ordinaria'))!;

async function conData(w: VueWrapper, data: string) {
    const vm = w.vm as any;
    vm.form.fornitore_id = 10; await flushPromises();
    vm.form.data_documento = data; await flushPromises();

    return vm;
}

describe('una sola gestione ordinaria, a cavallo d\'anno (Coda 192)', () => {
    test('la fattura del 15/11/2025 è della gestione 2025/26: la spunta resta spenta', async () => {
        const vm = await conData(monta([ORDINARIA_2025_26]), '2025-11-15');
        expect(vm.form.gestione_id).toBe(36);
        expect(vm.form.is_pregresso).toBe(false);
    });

    test('la fattura del 20/10/2025, prima della gestione, si spunta da sola e la pagina dice perché', async () => {
        const w = monta([ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-10-20');
        expect(vm.form.is_pregresso).toBe(true);
        expect(w.text()).toContain('La data è prima dell\'inizio della gestione «Ordinaria 2025/26» (01/11/2025)');
    });

    test('la (a) della prova insieme: la pregressa dice in quale esercizio si registra e con quale data, e che il documento tiene la sua', async () => {
        const w = monta([ORDINARIA_2025_26]);
        await conData(w, '2025-10-20');
        expect(w.get('[data-testid="pregressa-nel-giornale"]').text()).toBe('Si registra nell\'«Esercizio 2026» al 01/01/2026; il documento tiene il 20/10/2025.');
    });

    test('la (a): una data dentro l\'esercizio non dice niente del giornale', async () => {
        const w = monta([ORDINARIA_2025_26]);
        await conData(w, '2026-03-10');
        expect(w.find('[data-testid="pregressa-nel-giornale"]').exists()).toBe(false);
    });

    test('Coda 1103: senza la spunta la frase si vede lo stesso, sotto la data: il 15/11/2025 è della gestione 2025/26, ma va nel 2026 al primo giorno', async () => {
        const w = monta([ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-11-15');
        expect(vm.form.is_pregresso).toBe(false);
        expect(w.get('[data-testid="pregressa-nel-giornale"]').text()).toBe('Si registra nell\'«Esercizio 2026» al 01/01/2026; il documento tiene il 15/11/2025.');
        // Sta sotto la data, non nel riquadro della spunta.
        expect(w.get('#is_pregresso').element.closest('div.p-3')!.querySelector('[data-testid="pregressa-nel-giornale"]')).toBeNull();
    });

    test('scettico della Coda 1103: con il 2025 terminato e il 2026 in corso la riga dell\'esercizio dice dove va, e la frase sotto dice solo il giorno', async () => {
        const e2025 = { id: 40, nome: 'Esercizio 2025', stato: 'terminato', data_inizio: '2025-01-01', data_fine: '2025-12-31' };
        const e2026 = { ...ESERCIZIO_2026, data_fine: '2026-12-31' };
        const w = monta([{ ...ORDINARIA_2025_26, esercizio_ids: [40, 41] }], e2026, [e2026, e2025]);
        const vm = await conData(w, '2025-11-15');
        // La data è del 2025, che si scrive: la pagina propone il 2025, e non c'è niente da dire sul giorno.
        expect(vm.form.esercizio_id).toBe(40);
        expect(w.find('[data-testid="pregressa-nel-giornale"]').exists()).toBe(false);

        vm.scegliEsercizio(41); await flushPromises();
        expect(w.text()).toContain('la fattura va nell\'«Esercizio 2026», in corso');
        expect(w.get('[data-testid="pregressa-nel-giornale"]').text()).toBe('Si registra al 01/01/2026, il suo primo giorno; il documento tiene il 15/11/2025.');
    });

    test('tolta la spunta dall\'amministratore, la frase del programma sparisce', async () => {
        const w = monta([ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-10-20');
        await w.find('#is_pregresso').setValue(false);
        await w.find('#is_pregresso').setValue(true);
        expect(vm.form.is_pregresso).toBe(true);
        expect(w.text()).not.toContain('La data è prima dell\'inizio della gestione');
    });

    test('controprova: gestione 01/01–31/12/2026, fattura del 20/12/2025 → pregressa, come prima', async () => {
        const vm = await conData(monta([ORDINARIA_2026]), '2025-12-20');
        expect(vm.form.is_pregresso).toBe(true);
    });

    test('una gestione senza date (dati vecchi) guarda l\'inizio dell\'esercizio', async () => {
        const vm = await conData(monta([{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }]), '2025-12-20');
        expect(vm.form.is_pregresso).toBe(true);
    });

    test('cambiando il solo fornitore la spunta messa a mano resta', async () => {
        const w = monta([ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-11-15');
        await w.find('#is_pregresso').setValue(true);
        vm.form.fornitore_id = 11; await flushPromises();
        expect(vm.form.is_pregresso).toBe(true);
    });
});

describe('due gestioni ordinarie nello stesso esercizio (Coda 195, decisione 788)', () => {
    test('la fattura del 15/11/2025 propone «Ordinaria 2025/26», che la contiene', async () => {
        const vm = await conData(monta([ORDINARIA_2026, ORDINARIA_2025_26]), '2025-11-15');
        expect(vm.form.gestione_id).toBe(36);
        expect(vm.form.is_pregresso).toBe(false);
    });

    test('la fattura del 10/03/2026, dentro tutte e due: nessuna proposta, la pagina chiede, la spunta non si mette', async () => {
        const w = monta([ORDINARIA_2026, ORDINARIA_2025_26]);
        const vm = await conData(w, '2026-03-10');
        expect(vm.form.gestione_id).toBeNull();
        expect(vm.form.is_pregresso).toBe(false);
        expect(w.text()).toContain('Scegli la gestione: ce ne sono due ordinarie in questo esercizio.');
    });

    test('la data prima di tutte e due: nessuna gestione, e senza gestione la spunta non si mette da sola', async () => {
        const vm = await conData(monta([ORDINARIA_2026, ORDINARIA_2025_26]), '2025-05-10');
        expect(vm.form.gestione_id).toBeNull();
        expect(vm.form.is_pregresso).toBe(false);
    });

    test('scelta la gestione, la spunta si ricalcola sulla sua data di inizio', async () => {
        const w = monta([ORDINARIA_2026, ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-05-10');
        menuGestione(w).vm.$emit('update:modelValue', 35); await flushPromises();
        expect(vm.form.gestione_id).toBe(35);
        expect(vm.form.is_pregresso).toBe(true);
    });

    test('la gestione scelta dall\'amministratore non cambia più con la data', async () => {
        const w = monta([ORDINARIA_2026, ORDINARIA_2025_26]);
        const vm = await conData(w, '2026-03-10');
        menuGestione(w).vm.$emit('update:modelValue', 35); await flushPromises();
        vm.form.data_documento = '2025-11-15'; await flushPromises();
        expect(vm.form.gestione_id).toBe(35);
    });

    test('esercizio 2027 scelto: la gestione del 2027, non quella del 2026 che il menu non mostra', async () => {
        const e2027 = { id: 42, nome: 'Esercizio 2027', stato: 'aperto', data_inizio: '2027-01-01' };
        const w = monta(
            [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', esercizio_ids: [41] }, { id: 37, nome: 'Ordinaria 2027', tipo: 'ordinaria', esercizio_ids: [42] }],
            e2027, [ESERCIZIO_2026, e2027],
        );
        expect((w.vm as any).form.gestione_id).toBe(37);
    });

    test('dopo il salvataggio, il documento dopo nel lotto ha la stessa regola', async () => {
        const w = monta([ORDINARIA_2026, ORDINARIA_2025_26]);
        const vm = await conData(w, '2025-11-15');
        menuGestione(w).vm.$emit('update:modelValue', 35); await flushPromises();
        vm.resettaFormPerNuovoDocumento(); await flushPromises();
        vm.form.data_documento = '2025-11-15'; await flushPromises();
        expect(vm.form.gestione_id).toBe(36);
        vm.form.data_documento = '2026-12-10'; await flushPromises();
        expect(vm.form.gestione_id).toBe(35);
    });
});
