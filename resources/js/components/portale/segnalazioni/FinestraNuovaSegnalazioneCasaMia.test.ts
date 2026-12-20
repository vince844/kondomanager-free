// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La finestra «Nuova segnalazione»: la frase del guasto solo tuo sotto «Dove» (decisione 1360).
 *
 * Chi sceglie «Casa mia» legge, sotto l'aiuto di «Dove», una riga in più: un guasto solo suo (la caldaia, un rubinetto) di
 * solito non è del condominio, e la segnalazione si può mandare lo stesso. È `p[data-aiuto="casa-mia"]`, con la chiave
 * `portale.segnalazioni.finestra.aiuto_casa_mia`, subito dopo la riga di `aiuto_dove` e con le sue stesse classi
 * (`text-xs text-muted-foreground`). Con le altre sette parti non c'è. **Non blocca niente**: con «Casa mia» la
 * segnalazione parte come con le altre, perché un'infiltrazione si vede in casa ma nasce dal tetto.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nuovaDelPalazzo } from '@/lib/portale/casiDiProva';
import type { NuovaSegnalazione } from '@/types/portale';

const richieste = vi.hoisted(() => ({ manda: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/lib/portale/segnalazioni', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/segnalazioni')>()),
    mandaLaSegnalazione: richieste.manda,
}));
(globalThis as Record<string, unknown>).route = () => ({ has: () => true, current: () => false });
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
URL.createObjectURL = vi.fn(() => 'blob:finto');
URL.revokeObjectURL = vi.fn();

const Finestra = (await import('./FinestraNuovaSegnalazione.vue')).default;

const ALTRE = ['ingresso', 'scale', 'ascensore', 'cortile', 'tetto_facciata', 'box_cantine', 'altro'];
const FRASE = '[data-aiuto="casa-mia"]';
let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const clic = async (s: string) => {
    q(s)!.click();
    await aspetta();
};
const scrivi = async (s: string, testo: string) => {
    const campo = q(s) as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta();
};
const VIA_ROMA = nuovaDelPalazzo(6) as NuovaSegnalazione;

async function apri(giaScritta: Record<string, unknown> | null = null) {
    w = mount(Finestra, { props: { open: true, nuova: VIA_ROMA, giaScritta } as never, attachTo: document.body });
    await aspetta();
}

beforeEach(() => {
    richieste.manda.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('«Casa mia»: la frase del guasto solo tuo', () => {
    test('all\'apertura non c\'è, e nemmeno con le altre sette parti', async () => {
        await apri();
        expect(q(FRASE)).toBeNull();
        for (const parte of ALTRE) {
            await clic(`[data-dove="${parte}"]`);
            expect(q(FRASE), parte).toBeNull();
        }
    });

    test('con «Casa mia» compare sotto l\'aiuto di «Dove», nel suo gruppo e con le sue classi; con un\'altra parte se ne va', async () => {
        await apri();
        await clic('[data-dove="casa_mia"]');

        const frase = q(FRASE)!;
        expect(frase.tagName).toBe('P');
        expect(frase.textContent!.trim()).toBe('portale.segnalazioni.finestra.aiuto_casa_mia');
        expect(frase.closest('[data-gruppo]')!.getAttribute('data-gruppo')).toBe('dove');
        expect(frase.previousElementSibling!.textContent!.trim()).toBe('portale.segnalazioni.finestra.aiuto_dove');
        expect(frase.classList.contains('text-xs')).toBe(true);
        expect(frase.classList.contains('text-muted-foreground')).toBe(true);
        // L'aiuto di «Dove» resta com'è: la frase si aggiunge, non lo sostituisce.
        expect(q('[data-gruppo="dove"]')!.textContent).toContain('portale.segnalazioni.finestra.aiuto_dove');

        await clic('[data-dove="scale"]');
        expect(q(FRASE)).toBeNull();
    });

    test('non blocca niente: con «Casa mia» la segnalazione parte come con le altre parti', async () => {
        await apri();
        await scrivi('[data-campo="titolo"]', 'La caldaia non parte');
        await scrivi('[data-campo="descrizione"]', 'Da stamattina la caldaia di casa non si accende.');
        await clic('[data-dove="casa_mia"]');

        const manda = q('[data-azione="manda"]') as HTMLButtonElement;
        expect(manda.disabled).toBe(false);
        await clic('[data-azione="manda"]');
        expect(richieste.manda).toHaveBeenCalledTimes(1);
        expect(richieste.manda.mock.calls[0][1]).toMatchObject({ titolo: 'La caldaia non parte', dove: 'casa_mia' });
    });

    test('una segnalazione già scritta con «Casa mia» si apre con la frase', async () => {
        await apri({ titolo: 'Macchia sul soffitto', descrizione: 'Si allarga quando piove.', dove: 'casa_mia', pubblica: false });
        expect(q(FRASE)).not.toBeNull();
    });
});
