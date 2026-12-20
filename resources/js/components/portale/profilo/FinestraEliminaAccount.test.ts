// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Elimina l'account» (compito 7, fase 4; giro di correzioni 1, decisione 709): `components/portale/profilo/FinestraEliminaAccount.vue`.
 * La bozza mostra solo il collegamento rosso; la finestra segue lo standard della decisione 608, come `FinestraDelega.vue`:
 * ancorata in alto, un gruppo con il titolo piccolo (la password), il riepilogo fisso in fondo accanto ai pulsanti. **Non
 * elimina**: manda una richiesta allo studio. Props `open`, `mandaUrl`; emette `update:open`. «Manda la richiesta», nero, chiama
 * `chiediDiEliminare(mandaUrl, password, …)`; gli errori sotto il campo; mandata, la finestra si chiude.
 * Compito 8 (decisione 716): la forma della «Disattiva» dei due passaggi, una scritta sola sul campo («La tua password, per
 * conferma»), senza il titolo piccolo del gruppo e senza la riga d'aiuto (i dati che restano allo studio passano sotto il titolo).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const richieste = vi.hoisted(() => ({ elimina: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@/lib/portale/profilo', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/profilo')>()),
    chiediDiEliminare: richieste.elimina,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./FinestraEliminaAccount.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const classi = (e: HTMLElement, attese: string) => attese.split(/\s+/).every((c) => e.classList.contains(c));
const scrivi = async (testo: string) => {
    const campo = q('[data-campo="password"]') as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta();
};
async function apri() {
    w = mount(Finestra, { props: { open: true, mandaUrl: '/user/profilo/eliminazione' } as never, attachTo: document.body });
    await aspetta();

    return q('[data-finestra="elimina-account"]')!;
}

beforeEach(() => {
    richieste.elimina.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra', () => {
    test('ancorata in alto; il titolo, la riga sotto, una scritta sola sul campo della password, il riepilogo in fondo', async () => {
        const finestra = await apri();

        expect(classi(finestra, 'top-[8vh] translate-y-0 sm:max-w-[480px]')).toBe(true);
        expect(finestra.textContent).toContain('portale.persona.elimina.titolo');
        expect(finestra.textContent).toContain('portale.persona.elimina.sottotitolo');
        const gruppo = q('[data-gruppo="password"]')!;
        expect(gruppo.querySelectorAll('label')).toHaveLength(1);
        expect(gruppo.querySelector('label')!.textContent).toBe('portale.persona.elimina.password');
        expect(gruppo.textContent).not.toContain('portale.persona.elimina.gruppo');
        expect(gruppo.textContent).not.toContain('portale.persona.elimina.aiuto');
        const campo = q('[data-campo="password"]') as HTMLInputElement;
        expect(campo.type).toBe('password');
        expect(campo.getAttribute('autocomplete')).toBe('current-password');
        expect(q('[data-riepilogo]')!.textContent).toContain('portale.persona.elimina.riepilogo');
        expect(q('[data-azione="annulla"]')!.textContent).toContain('portale.persona.elimina.annulla');
        expect(q('[data-azione="elimina"]')!.textContent).toContain('portale.persona.elimina.conferma');
        // Una richiesta, non un'eliminazione: il pulsante principale nero, non rosso.
        const elimina = q('[data-azione="elimina"]')!;
        expect([...elimina.classList].some((c) => /^bg-(primary|slate-900|foreground|neutral-950)$/.test(c))).toBe(true);
        expect(elimina.classList.contains('bg-destructive')).toBe(false);
        expect(elimina.classList.contains('bg-red-600')).toBe(false);
        // Prima l'azione, poi «Annulla», come nelle finestre dello studio (decisione 1547).
        expect(elimina.compareDocumentPosition(q('[data-azione="annulla"]')!) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('«Manda la richiesta» spento senza la password; poi manda la password; mandata, la finestra si chiude', async () => {
        await apri();
        const elimina = () => q('[data-azione="elimina"]') as HTMLButtonElement;
        expect(elimina().disabled).toBe(true);
        await scrivi('segreta');
        expect(elimina().disabled).toBe(false);
        elimina().click();
        await aspetta();

        expect(richieste.elimina).toHaveBeenCalledTimes(1);
        expect(richieste.elimina.mock.calls[0].slice(0, 2)).toEqual(['/user/profilo/eliminazione', 'segreta']);
        richieste.elimina.mock.calls[0][2].onSuccess?.();
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('l\'errore del server sotto il campo; «Annulla» chiude senza mandare; riaperta, riparte vuota', async () => {
        richieste.elimina.mockImplementation((_u: string, _p: string, o: { onError: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o.onError({ password: 'La password non è giusta.' });
            o.onFinish?.();
        });
        await apri();
        await scrivi('sbagliata');
        (q('[data-azione="elimina"]') as HTMLButtonElement).click();
        await aspetta();
        expect(q('[data-errore="password"]')!.textContent).toBe('La password non è giusta.');
        expect(q('[data-errore="password"]')!.classList.contains('text-destructive')).toBe(true);

        (q('[data-azione="annulla"]') as HTMLButtonElement).click();
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
        await w!.setProps({ open: false });
        await aspetta();
        await w!.setProps({ open: true });
        await aspetta();
        expect((q('[data-campo="password"]') as HTMLInputElement).value).toBe('');
        expect(q('[data-errore="password"]')).toBeNull();
        expect(richieste.elimina).toHaveBeenCalledTimes(1);
    });
});
