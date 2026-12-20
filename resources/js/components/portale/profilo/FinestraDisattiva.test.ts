// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Disattiva i due passaggi» (compito 8, fase 4; bozza dei due passaggi, scena 4): `components/portale/profilo/FinestraDisattiva.vue`.
 * Props `open`, `duePassaggi`; emette `update:open`. Una scritta sola sul campo («La tua password, per conferma»), le conseguenze
 * sotto il titolo, l'email nel riepilogo. «Disattiva» conferma la password e poi disattiva; alla fine chiede indietro i due
 * passaggi e si chiude.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { accessoDelCaso } from '@/lib/portale/casiDiProva';

const finti = vi.hoisted(() => ({ password: vi.fn(), disattiva: vi.fn(), aggiorna: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@/lib/portale/duePassaggi', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/duePassaggi')>()),
    confermaLaPassword: finti.password,
    disattivaIDuePassaggi: finti.disattiva,
    aggiornaIDuePassaggi: finti.aggiorna,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./FinestraDisattiva.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const scrivi = async (testo: string) => {
    const campo = q('[data-campo="password"]') as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta();
};
async function apri() {
    w = mount(Finestra, { props: { open: true, duePassaggi: accessoDelCaso('in_regola').due_passaggi } as never, attachTo: document.body });
    await aspetta();
}

beforeEach(() => {
    Object.values(finti).forEach((f) => f.mockReset());
    finti.password.mockResolvedValue({ ok: true, dati: null });
    finti.disattiva.mockResolvedValue({ ok: true, dati: null });
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra', () => {
    test('ancorata in alto; le conseguenze sotto il titolo; una scritta sola sul campo; il riepilogo con l\'email', async () => {
        await apri();
        const finestra = q('[data-finestra="disattiva"]')!;

        expect(['top-[8vh]', 'translate-y-0', 'sm:max-w-[480px]'].every((c) => finestra.classList.contains(c))).toBe(true);
        expect(finestra.textContent).toContain('portale.due_passaggi.disattiva.titolo');
        expect(finestra.textContent).toContain('portale.due_passaggi.disattiva.sottotitolo');
        const gruppo = q('[data-gruppo="password"]')!;
        expect(gruppo.querySelectorAll('label')).toHaveLength(1);
        expect(gruppo.querySelector('label')!.textContent).toBe('portale.due_passaggi.disattiva.password');
        expect(gruppo.querySelector('.uppercase')).toBeNull();
        const campo = q('[data-campo="password"]') as HTMLInputElement;
        expect(campo.type).toBe('password');
        expect(campo.getAttribute('placeholder')).toBeNull();
        expect(q('[data-riepilogo] b')!.textContent).toBe('portale.due_passaggi.disattiva.riepilogo_grassetto');
        expect(q('[data-riepilogo]')!.textContent).toContain('portale.due_passaggi.disattiva.riepilogo_dopo');
        expect((q('[data-azione="disattiva"]') as HTMLButtonElement).disabled).toBe(true);
    });

    test('«Disattiva» conferma la password, poi disattiva, chiede indietro i due passaggi e si chiude', async () => {
        await apri();
        await scrivi('giusta');
        (q('[data-azione="disattiva"]') as HTMLButtonElement).click();
        await aspetta();

        expect(finti.password).toHaveBeenCalledWith('/user/profilo/due-passaggi/password', 'giusta');
        expect(finti.disattiva).toHaveBeenCalledWith('/user/profilo/due-passaggi');
        expect(finti.aggiorna).toHaveBeenCalledTimes(1);
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('la password sbagliata: il messaggio sotto il campo, niente disattivazione; «Annulla» chiude', async () => {
        finti.password.mockResolvedValueOnce({ ok: false, motivo: 'non_valido', messaggio: 'La password non è giusta.' });
        await apri();
        await scrivi('sbagliata');
        (q('[data-azione="disattiva"]') as HTMLButtonElement).click();
        await aspetta();

        expect(q('[data-errore="password"]')!.textContent).toBe('La password non è giusta.');
        expect(q('[data-errore="password"]')!.classList.contains('text-destructive')).toBe(true);
        expect(finti.disattiva).not.toHaveBeenCalled();
        (q('[data-azione="annulla"]') as HTMLButtonElement).click();
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});
