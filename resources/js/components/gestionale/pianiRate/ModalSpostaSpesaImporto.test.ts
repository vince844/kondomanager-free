// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'importo di «Sposta spesa» con la virgola (1.13.0-beta.2): il campo è quello del denaro delle altre finestre (`MoneyInput`, «1.200,00»), e il
 * confronto con la disponibilità della sorgente legge la cifra italiana. Prima il campo era un testo con il segnaposto «0.00», e «200,00» il server lo
 * rifiutava con «amount deve essere un numero.»; il confronto con `parseFloat` leggeva «1.300,00» come € 1,30. Con zero il pulsante resta spento.
 *
 * La finestra dice anche che cosa succede al residuo dopo l'apertura del nuovo esercizio (1159 (c)): niente più rate sull'anno che termina, lo recupererà
 * il conguaglio all'approvazione del rendiconto (al futuro, 1157).
 */

import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';

let moduloCorrente: any = null;
vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        moduloCorrente = reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn() });
        return moduloCorrente;
    },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const ModalSpostaSpesa = (await import('@/components/gestionale/pianiRate/ModalSpostaSpesa.vue')).default;

const sorgenti = [{ id: 1, nome: 'Pulizie', importo_residuo: 120000, formatted_residuo: '1.200,00', tipo: 'spesa' }];
const destinazioni = [{ id: 1, nome: 'Pulizie', tipo: 'spesa' }, { id: 3, nome: 'Giardino', tipo: 'spesa' }];

let finestra: VueWrapper | null = null;

async function monta() {
    finestra = mount(ModalSpostaSpesa, { attachTo: document.body, props: { show: true, pianoRateId: 1, condominioId: 1, sources: sorgenti as never, destinations: destinazioni as never } });
    await flushPromises();
    moduloCorrente.source_id = '1';
    moduloCorrente.destination_id = '3';
    moduloCorrente.reason = 'Il giardino costa di più';
    await nextTick();
}

async function importo(valore: string) {
    moduloCorrente.amount = valore;
    await nextTick();
}

const pulsante = () => [...document.body.querySelectorAll('button')].find((b) => b.textContent?.includes('Esegui spostamento')) as HTMLButtonElement;
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');

beforeEach(() => {
    (window as any).HTMLElement.prototype.hasPointerCapture = () => false;
    (window as any).HTMLElement.prototype.scrollIntoView = () => {};
});

afterEach(() => {
    finestra?.unmount();
    finestra = null;
    document.body.innerHTML = '';
});

describe('l\'importo con la virgola', () => {
    test('il campo è quello del denaro, con la virgola: nessun segnaposto «0.00»', async () => {
        await monta();

        const campo = document.body.querySelector('[data-testid="importo-sposta-spesa"]') as HTMLInputElement | null;
        expect(campo).not.toBeNull();
        expect(campo!.getAttribute('placeholder')).toBe('0,00');
        expect(document.body.querySelector('input[placeholder="0.00"]')).toBeNull();
    });

    test('«200,00» su € 1.200,00 disponibili: niente avviso, il pulsante si accende', async () => {
        await monta();
        await importo('200,00');

        expect(testo()).not.toContain('Importo superiore alla disponibilità');
        expect(pulsante().disabled).toBe(false);
    });

    test('«1.300,00» su € 1.200,00 disponibili: l\'avviso, il pulsante spento (prima si leggeva € 1,30)', async () => {
        await monta();
        await importo('1.300,00');

        expect(testo()).toContain('Importo superiore alla disponibilità!');
        expect(pulsante().disabled).toBe(true);
    });

    test('«1.200,00», tutta la disponibilità, si può spostare; «0,00» no', async () => {
        await monta();
        await importo('1.200,00');
        expect(pulsante().disabled).toBe(false);

        await importo('0,00');
        expect(pulsante().disabled).toBe(true);
    });

    test('l\'avviso della disponibilità non scende sotto i 12 px', () => {
        const sorgente = readFileSync('resources/js/components/gestionale/pianiRate/ModalSpostaSpesa.vue', 'utf8');

        expect(sorgente).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });
});

describe('il residuo dopo l\'apertura (1159 (c))', () => {
    test('finché l\'esercizio è in corso si mette a rate; dopo l\'apertura lo recupererà il conguaglio, non il preventivo del nuovo', async () => {
        await monta();

        expect(testo()).toContain('Finché l\'esercizio è in corso comparirà come voce da finanziare la prossima volta che ricalcoli o crei un piano rate dello stesso esercizio');
        expect(testo()).toContain('Dopo l\'apertura del nuovo esercizio non si mette più a rate: lo recupererà il conguaglio, quando si approverà il rendiconto.');
    });
});
