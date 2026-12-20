// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Come pagare»: il conto su cui fare il bonifico, con l'IBAN da copiare (decisione di Vincenzo del 14/11/2026).
 *
 * `ComePagare` riceve `comePagare` (un `ComePagare`, o `null` se l'amministratore non ha ancora scelto il conto).
 * - La radice è `[data-riquadro="come-pagare"]`.
 * - Con il conto: `[data-campo="intestatario"]`, `[data-campo="iban"]`, `[data-campo="banca"]` solo se c'è, e il
 *   pulsante `button[type="button"][data-azione="copia-iban"]`.
 * - Il pulsante copia **la stessa stringa che si legge**: `navigator.clipboard.writeText(<iban ricevuto>)`. Poi compare
 *   `[data-esito="copiato"]`; se la copia non riesce, `[data-esito="non-copiato"]`, e l'IBAN resta scritto.
 * - Senza il conto: `[data-campo="conto-mancante"]`, nessun pulsante e nessun IBAN.
 * - Giro di correzioni 1: l'esito porta il suo tono, `data-tono="positivo"` o `"critico"`, e i colori vengono da
 *   `classiDelTono`, non da classi scritte qui.
 * - Compito 1 del portale: la riga nuova `[data-campo="causale"]`, solo se il server manda la causale, con la frase
 *   `portale.come_pagare.causale_aiuto`; la causale si scrive com'è arrivata.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const ComePagare = (await import('./ComePagare.vue')).default;

const monta = (comePagare: unknown) => mount(ComePagare, { props: { comePagare } as never });
const pulsante = (w: ReturnType<typeof monta>) => w.find('button[data-azione="copia-iban"]');
const scrivi = vi.fn<(testo: string) => Promise<undefined>>(async () => undefined);

beforeEach(() => {
    scrivi.mockReset();
    scrivi.mockResolvedValue(undefined);
    Object.defineProperty(globalThis.navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
});
afterEach(() => {
    Object.defineProperty(globalThis.navigator, 'clipboard', { value: undefined, configurable: true });
});

describe('ComePagare — il conto scelto dall\'amministratore', () => {
    test('mostra a chi è intestato, l\'IBAN e la banca', () => {
        const w = monta(posizioneDiProva(1)!.come_pagare);

        expect(w.find('[data-riquadro="come-pagare"]').exists()).toBe(true);
        expect(w.find('[data-campo="intestatario"]').text()).toContain('Condominio dei Tigli');
        expect(w.find('[data-campo="iban"]').text()).toBe('IT60 X054 2811 1010 0000 0123 456');
        expect(w.find('[data-campo="banca"]').text()).toContain('Banca di prova');
        expect(w.find('[data-campo="conto-mancante"]').exists()).toBe(false);
    });

    test('senza il nome della banca la riga non c\'è', () => {
        expect(monta(posizioneDiProva(2)!.come_pagare).find('[data-campo="banca"]').exists()).toBe(false);
    });

    test('il pulsante non manda un modulo e copia la stessa stringa che si legge', async () => {
        const w = monta(posizioneDiProva(2)!.come_pagare);

        expect(pulsante(w).attributes('type')).toBe('button');
        expect(pulsante(w).text()).toContain('portale.come_pagare.copia');
        await pulsante(w).trigger('click');
        await flushPromises();

        expect(scrivi).toHaveBeenCalledTimes(1);
        expect(scrivi).toHaveBeenCalledWith('IT02 L123 4512 3451 2345 6789 012');
        expect(scrivi.mock.calls[0][0]).toBe(w.find('[data-campo="iban"]').text());
        expect(w.find('[data-esito="copiato"]').text()).toContain('portale.come_pagare.copiato');
        expect(w.find('[data-esito="copiato"]').attributes('data-tono')).toBe('positivo');
        expect(w.find('[data-esito="non-copiato"]').exists()).toBe(false);
    });

    test('prima di premere non c\'è nessun esito', () => {
        expect(monta(posizioneDiProva(1)!.come_pagare).find('[data-esito]').exists()).toBe(false);
    });

    test('se la copia non riesce lo dice, e l\'IBAN resta da copiare a mano', async () => {
        scrivi.mockRejectedValue(new Error('negato'));
        const w = monta(posizioneDiProva(1)!.come_pagare);

        await pulsante(w).trigger('click');
        await flushPromises();

        expect(w.find('[data-esito="non-copiato"]').text()).toContain('portale.come_pagare.non_copiato');
        expect(w.find('[data-esito="non-copiato"]').attributes('data-tono')).toBe('critico');
        expect(w.find('[data-esito="copiato"]').exists()).toBe(false);
        expect(w.find('[data-campo="iban"]').text()).toBe('IT60 X054 2811 1010 0000 0123 456');
    });

    test('dove il browser non permette di copiare non resta appeso', async () => {
        Object.defineProperty(globalThis.navigator, 'clipboard', { value: undefined, configurable: true });
        const w = monta(posizioneDiProva(1)!.come_pagare);

        await pulsante(w).trigger('click');
        await flushPromises();

        expect(w.find('[data-esito="non-copiato"]').exists()).toBe(true);
    });
});

describe('ComePagare — la causale', () => {
    test('c\'è la causale proposta dallo studio, com\'è arrivata, con la frase che dice di copiarla', () => {
        const w = monta(posizioneDiProva(6)!.come_pagare);

        expect(w.find('[data-campo="causale"]').text()).toContain('Rossi, int. 4, rata 4/2026');
        expect(w.find('[data-campo="causale"]').text()).toContain('portale.come_pagare.causale');
        expect(w.text()).toContain('portale.come_pagare.causale_aiuto');
    });

    test('senza una causale la riga non c\'è', () => {
        const w = monta(posizioneDiProva(2)!.come_pagare);

        expect(posizioneDiProva(2)!.come_pagare!.causale).toBeNull();
        expect(w.find('[data-campo="causale"]').exists()).toBe(false);
        expect(w.find('[data-campo="iban"]').exists()).toBe(true);
    });
});

describe('ComePagare — il conto non ancora scelto', () => {
    test('lo dice, senza un IBAN e senza il pulsante', () => {
        const w = monta(posizioneDiProva(5)!.come_pagare);

        expect(w.find('[data-riquadro="come-pagare"]').exists()).toBe(true);
        expect(w.find('[data-campo="conto-mancante"]').text()).toContain('portale.come_pagare.conto_mancante');
        expect(w.find('[data-campo="iban"]').exists()).toBe(false);
        expect(pulsante(w).exists()).toBe(false);
    });
});
