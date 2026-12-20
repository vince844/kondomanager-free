// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Esci» del portale (decisione del 22/11/2026): `resources/js/lib/portale/esci.ts` esporta `esciDalPortale()`, che fa ciò
 * che fa «Esci» dello studio (`handleLogout` di `resources/js/components/UserMenuContent.vue`), e che usano il menu del
 * profilo e il foglio «Altro»:
 * 1. conta i gesti della sala non arrivati al server (`contaIlLavoroNonArrivato()` di `@/lib/senzaRete/uscita`);
 * 2. se ce ne sono, chiede conferma con la stessa frase dello studio, dal file di lingua:
 *    `confirm(transChoice('portale.profilo.esci_conferma', <quanti>))`; se la conferma è negata, non esce e non cancella;
 * 3. cancella il lavoro della sala tenuto nel browser: `cancellaIlLavoroSenzaRete({ ancheLaCoda: true })`;
 * 4. esce: `router.post(route('logout'), {}, { onSuccess: () => router.flushAll() })`.
 * Restituisce una promessa, che finisce quando la richiesta è partita (o quando si è deciso di restare).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';

const finti = vi.hoisted(() => ({
    post: vi.fn(),
    flushAll: vi.fn(),
    conta: vi.fn(async () => 0),
    cancella: vi.fn(async () => undefined),
}));
vi.mock('@inertiajs/vue3', () => ({ router: { post: finti.post, flushAll: finti.flushAll } }));
vi.mock('@/lib/senzaRete/uscita', () => ({ contaIlLavoroNonArrivato: finti.conta, cancellaIlLavoroSenzaRete: finti.cancella }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const { esciDalPortale } = await import('./esci');

const conferma = vi.fn(() => true);

beforeEach(() => {
    finti.post.mockClear();
    finti.flushAll.mockClear();
    finti.conta.mockReset();
    finti.conta.mockImplementation(async () => 0);
    finti.cancella.mockClear();
    conferma.mockReset();
    conferma.mockReturnValue(true);
    vi.stubGlobal('confirm', conferma);
});

describe('esciDalPortale', () => {
    test('senza gesti non arrivati: cancella il lavoro della sala, anche la coda, poi esce, senza chiedere niente', async () => {
        await esciDalPortale();

        expect(conferma).not.toHaveBeenCalled();
        expect(finti.cancella).toHaveBeenCalledTimes(1);
        expect(finti.cancella).toHaveBeenCalledWith({ ancheLaCoda: true });
        expect(finti.post).toHaveBeenCalledTimes(1);
        expect(finti.post.mock.calls[0][0]).toBe('/logout');
        expect(finti.post.mock.calls[0][1]).toEqual({});
    });

    test('prima conta, poi cancella, poi esce: in quest\'ordine', async () => {
        await esciDalPortale();

        expect(finti.conta.mock.invocationCallOrder[0]).toBeLessThan(finti.cancella.mock.invocationCallOrder[0]);
        expect(finti.cancella.mock.invocationCallOrder[0]).toBeLessThan(finti.post.mock.invocationCallOrder[0]);
    });

    test('uscito, svuota le pagine tenute da Inertia', async () => {
        await esciDalPortale();
        const opzioni = finti.post.mock.calls[0][2] as { onSuccess: () => void };

        expect(finti.flushAll).not.toHaveBeenCalled();
        opzioni.onSuccess();
        expect(finti.flushAll).toHaveBeenCalledTimes(1);
    });

    test('con gesti della sala non arrivati lo chiede, con la frase dello studio; se si resta, non cancella e non esce', async () => {
        finti.conta.mockImplementation(async () => 3);
        conferma.mockReturnValue(false);

        await esciDalPortale();

        expect(conferma).toHaveBeenCalledTimes(1);
        expect(conferma.mock.calls[0][0]).toContain('portale.profilo.esci_conferma#3');
        expect(finti.cancella).not.toHaveBeenCalled();
        expect(finti.post).not.toHaveBeenCalled();
    });

    test('con un gesto non arrivato e la conferma data: cancella e esce', async () => {
        finti.conta.mockImplementation(async () => 1);

        await esciDalPortale();

        expect(conferma.mock.calls[0][0]).toContain('portale.profilo.esci_conferma#1');
        expect(finti.cancella).toHaveBeenCalledWith({ ancheLaCoda: true });
        expect(finti.post).toHaveBeenCalledTimes(1);
        expect(finti.post.mock.calls[0][0]).toBe('/logout');
    });
});
