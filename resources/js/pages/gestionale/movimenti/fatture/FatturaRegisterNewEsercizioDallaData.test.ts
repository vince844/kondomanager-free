// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'esercizio della fattura dalla data (decisione 1097), nella pagina vera. Via Roma ha aperto il 2026/2027: «Esercizio 2025/2026» terminato
 * (01/11/2025–31/10/2026), «Esercizio 2026/2027» in corso (01/11/2026–31/10/2027), la pagina parte dall'in corso. Una fattura datata 20/10/2026 finiva
 * nel 2026/2027 al 01/11/2026, perché il modulo partiva dall'esercizio della pagina e nessuno lo cambiava (trovato a video sulla 8012, condominio 206).
 * Ora la data propone il terminato, la riga vicino alla data dice dove va e offre l'altro, e la scelta a mano resta; la simulazione del budget, la
 * gestione e la spunta «Debito esercizio precedente» seguono l'esercizio scelto.
 *
 * Cosa resta scoperto: il server (`StoreFatturaRequest` accetta l'esercizio fra gli scrivibili, `giornoNelGiornale` dà il giorno della scrittura).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalSpesaImprevista: true, ModalOverrideBudget: true, ModalImportaXml: true,
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' }, 'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" />' },
};

const TERMINATO = { id: 51, nome: 'Esercizio 2025/2026', stato: 'terminato', data_inizio: '2025-11-01T00:00:00.000000Z', data_fine: '2026-10-31T00:00:00.000000Z' };
const IN_CORSO = { id: 52, nome: 'Esercizio 2026/2027', stato: 'aperto', data_inizio: '2026-11-01T00:00:00.000000Z', data_fine: '2027-10-31T00:00:00.000000Z' };
// Le due ordinarie, una per esercizio; quella del terminato senza date (dati vecchi): la spunta guarda l'inizio dell'esercizio della fattura.
const ORDINARIA_25_26 = { id: 35, nome: 'Ordinaria 2025/26', tipo: 'ordinaria', esercizio_ids: [51] };
const ORDINARIA_26_27 = { id: 36, nome: 'Ordinaria 2026/27', tipo: 'ordinaria', esercizio_ids: [52], data_inizio: '2026-11-01', data_fine: '2027-10-31' };
// La voce: € 1.000,00 di residuo nel terminato, € 5.000,00 nell'in corso (decisione 1122).
const PULIZIE = { id: 55, nome: 'Pulizie', residuo_budget: 500_000, residuo_per_esercizio: { '51': 100_000, '52': 500_000 }, ultimi_movimenti: [] };

function monta(esercizi: Record<string, unknown>[] = [TERMINATO, IN_CORSO]) {
    return mount(FatturaRegisterNew, {
        props: {
            condominio: { id: 206, nome: 'Via Roma' }, condomini: [{ id: 206, nome: 'Via Roma' }],
            esercizio: IN_CORSO, esercizi, gestioni: [ORDINARIA_25_26, ORDINARIA_26_27],
            fornitori: [{ id: 10, ragione_sociale: 'Pulizie Srl', soggetto_ritenuta: false, regime_forfetario: false }],
            conti: [PULIZIE], banche: [], immobili: [], debiti_patrimoniali: [], fatture_pregresse_registrate: [],
            fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
}

const vm = (w: VueWrapper) => w.vm as any;
const riga = (w: VueWrapper) => w.find('[data-testid="esercizio-della-fattura"]');
const testo = (w: VueWrapper) => riga(w).text().replace(/\s+/g, ' ');

async function conData(w: VueWrapper, data: string) {
    vm(w).form.data_documento = data;
    await flushPromises();
}

describe('la fattura del 20/10/2026, con il 2026/2027 aperto', () => {
    test('la data propone il terminato, e la gestione, la spunta e il residuo lo seguono', async () => {
        const w = monta();
        await conData(w, '2026-10-20');

        expect(vm(w).form.esercizio_id).toBe(51);
        expect(vm(w).form.gestione_id).toBe(35);
        expect(vm(w).form.is_pregresso).toBe(false);

        vm(w).form.fornitore_id = 10;
        vm(w).form.righe[0].conto_id = 55;
        vm(w).form.righe[0].importo_imponibile = 100;
        vm(w).form.righe[0].aliquota_iva = 0;
        await flushPromises();
        expect(vm(w).budgetImpacts.find((i: any) => i.id === 55).residuo_cents).toBe(100_000);
    });

    test('la riga vicino alla data dice dove va e offre l\'in corso', async () => {
        const w = monta();
        await conData(w, '2026-10-20');

        expect(testo(w)).toContain('La data è dell\'«Esercizio 2025/2026», terminato: la fattura va lì.');
        expect(riga(w).find('button').text()).toBe('Mettila nell\'«Esercizio 2026/2027»');
    });

    test('messa a mano nell\'in corso, ci resta anche cambiando la data; la riga lo dice e offre di riportarla', async () => {
        const w = monta();
        await conData(w, '2026-10-20');
        await riga(w).find('button').trigger('click');
        await flushPromises();
        expect(vm(w).form.esercizio_id).toBe(52);
        expect(vm(w).form.gestione_id).toBe(36);

        await conData(w, '2026-10-25');
        expect(vm(w).form.esercizio_id).toBe(52);
        expect(testo(w)).toContain('La data è dell\'«Esercizio 2025/2026», terminato; la fattura va nell\'«Esercizio 2026/2027», in corso.');
        expect(riga(w).find('button').text()).toBe('Mettila nell\'«Esercizio 2025/2026»');

        await riga(w).find('button').trigger('click');
        await flushPromises();
        expect(vm(w).form.esercizio_id).toBe(51);
    });

    test('tornando a una data dell\'in corso, senza scelta a mano, torna all\'in corso', async () => {
        const w = monta();
        await conData(w, '2026-10-20');
        await conData(w, '2026-11-05');

        expect(vm(w).form.esercizio_id).toBe(52);
        expect(testo(w)).toContain('La data è dell\'«Esercizio 2026/2027», in corso: la fattura va lì.');
    });
});

describe('le altre date', () => {
    test('con il «Costo maturato» decide la sua fine: fattura del 05/11/2026 per ottobre, nel terminato', async () => {
        const w = monta();
        await conData(w, '2026-11-05');
        vm(w).form.competenza_dal = '2026-10-01';
        vm(w).form.competenza_al = '2026-10-31';
        await flushPromises();

        expect(vm(w).form.esercizio_id).toBe(51);
        expect(testo(w)).toContain('Il «Costo maturato» finisce nell\'«Esercizio 2025/2026», terminato: la fattura va lì.');
    });

    test('la nota di credito', async () => {
        const w = monta();
        vm(w).form.tipo_documento = 'nota_credito';
        await conData(w, '2026-10-20');

        expect(vm(w).form.esercizio_id).toBe(51);
        expect(testo(w)).toContain('la nota di credito va lì.');
    });

    test('una data in nessuno scrivibile non propone niente, e la riga non c\'è', async () => {
        const w = monta();
        await conData(w, '2025-03-10');

        expect(vm(w).form.esercizio_id).toBe(52);
        expect(riga(w).exists()).toBe(false);
    });

    test('con un solo esercizio in cui si scrive, niente riga', async () => {
        const w = monta([IN_CORSO]);
        await conData(w, '2026-11-05');

        expect(riga(w).exists()).toBe(false);
    });

    test('il documento dopo, nello stesso giro: rimesso il modulo, la stessa data del terminato propone di nuovo il terminato', async () => {
        const w = monta();
        await conData(w, '2026-10-20');
        vm(w).resettaFormPerNuovoDocumento();
        vm(w).form.data_documento = '2026-10-20';
        await flushPromises();

        expect(vm(w).form.esercizio_id).toBe(51);
    });
});
