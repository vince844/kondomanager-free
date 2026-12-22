// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Chiedi una correzione» (compito 7, fase 6; decisione 700 (4)): la finestra «Nuova segnalazione» del compito 5 si apre già
 * scritta. `FinestraNuovaSegnalazione.vue` riceve una prop in più, `giaScritta` (`SegnalazioneGiaScritta | null`, di serie
 * `null`): quando c'è, la finestra parte da lì (il titolo, la descrizione, «Dove», chi la vede) invece che vuota, anche
 * riaperta; «È urgente?» resta «No» e le foto vuote. Il resto della finestra non cambia.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { giaScrittaDelCaso, nuovaDelPalazzo } from '@/lib/portale/casiDiProva';
import type { NuovaSegnalazione } from '@/types/portale';

const richieste = vi.hoisted(() => ({ manda: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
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
URL.createObjectURL = vi.fn((f: Blob) => `blob:finto/${(f as File).name}`);
URL.revokeObjectURL = vi.fn();

const Finestra = (await import('./FinestraNuovaSegnalazione.vue')).default;

const VIA_ROMA = nuovaDelPalazzo(6) as NuovaSegnalazione;
// Con «Altro» il posto a parole è obbligatorio (decisione 1601): la correzione già scritta lo porta, e si può mandare subito.
const GIA = { ...giaScrittaDelCaso('con_assemblea'), dove_altro: 'i miei indirizzi' };
let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const valore = (s: string) => (q(s) as HTMLInputElement | HTMLTextAreaElement).value;

beforeEach(() => {
    richieste.manda.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra già scritta', () => {
    test('parte dal titolo, dalla descrizione, da «Altro» e da «Solo lo studio»; «È urgente?» no; si può mandare subito', async () => {
        w = mount(Finestra, { props: { open: true, nuova: VIA_ROMA, giaScritta: GIA } as never, attachTo: document.body });
        await aspetta();

        expect(valore('[data-campo="titolo"]')).toBe(GIA.titolo);
        expect(valore('[data-campo="descrizione"]')).toBe(GIA.descrizione);
        expect(q('[data-dove="altro"]')!.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-dove="scale"]')!.getAttribute('aria-pressed')).toBe('false');
        expect(q('[data-chi="studio"]')!.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-urgente="no"]')!.getAttribute('aria-pressed')).toBe('true');
        expect(document.body.querySelectorAll('[data-foto-scelta]')).toHaveLength(0);
        expect((q('[data-azione="manda"]') as HTMLButtonElement).disabled).toBe(false);

        (q('[data-azione="manda"]') as HTMLButtonElement).click();
        await aspetta();
        expect(richieste.manda.mock.calls[0].slice(0, 2)).toEqual([VIA_ROMA.manda_url, {
            titolo: GIA.titolo, descrizione: GIA.descrizione.trim(), dove: 'altro', dove_altro: 'i miei indirizzi', urgente: false, pubblica: false, allegati: [],
        }]);
    });

    test('riaperta, riparte dal testo già scritto, non da quello cambiato; senza `giaScritta` parte vuota come prima', async () => {
        w = mount(Finestra, { props: { open: true, nuova: VIA_ROMA, giaScritta: GIA } as never, attachTo: document.body });
        await aspetta();
        const titolo = q('[data-campo="titolo"]') as HTMLInputElement;
        titolo.value = 'Un altro titolo';
        titolo.dispatchEvent(new Event('input'));
        await aspetta();
        await w.setProps({ open: false });
        await aspetta();
        await w.setProps({ open: true });
        await aspetta();
        expect(valore('[data-campo="titolo"]')).toBe(GIA.titolo);

        w.unmount();
        document.body.innerHTML = '';
        w = mount(Finestra, { props: { open: true, nuova: VIA_ROMA } as never, attachTo: document.body });
        await aspetta();
        expect(valore('[data-campo="titolo"]')).toBe('');
        expect(q('[data-dove="altro"]')!.getAttribute('aria-pressed')).toBe('false');
    });
});
