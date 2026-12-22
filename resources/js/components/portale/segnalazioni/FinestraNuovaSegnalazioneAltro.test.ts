// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Nuova segnalazione» del portale: con «Altro» si scrive anche dove, a parole (1.13.0-beta.6, Coda 1179, decisione 1601).
 *
 * Paolo segnala «Perde il tubo della caldaia centrale», sceglie «Altro» e scrive «locale caldaia». Il campo (`input[data-campo="dove-altro"]`, «Dove, a parole»,
 * segnaposto «Per esempio: locale caldaia», al massimo 60 caratteri) compare sotto i bottoni solo con «Altro»; è obbligatorio (il pulsante resta spento senza
 * testo); con un'altra parte sparisce e il testo non si manda. Riaperta con un testo già scritto riparte da quello.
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

const CAMPO = 'input[data-campo="dove-altro"]';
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
const spento = () => (q('button[data-azione="manda"]') as HTMLButtonElement).disabled;

beforeEach(() => {
    richieste.manda.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('«Altro»: dove, a parole', () => {
    test('il campo non c\'è all\'apertura né con le altre parti; con «Altro» compare con il suo segnaposto e il limite', async () => {
        await apri();
        expect(q(CAMPO)).toBeNull();
        await clic('[data-dove="scale"]');
        expect(q(CAMPO)).toBeNull();
        await clic('[data-dove="altro"]');
        const campo = q(CAMPO) as HTMLInputElement;
        expect(campo).not.toBeNull();
        expect(campo.getAttribute('maxlength')).toBe('60');
        expect(campo.getAttribute('placeholder')).toBe('portale.segnalazioni.finestra.dove_altro_segnaposto');
        expect(q('[data-gruppo="dove-altro"]')!.textContent).toContain('portale.segnalazioni.finestra.dove_altro_etichetta');
    });

    test('è obbligatorio: senza testo il pulsante resta spento, con il testo si accende', async () => {
        await apri();
        await scrivi('input[data-campo="titolo"]', 'Perde il tubo della caldaia centrale');
        await scrivi('textarea[data-campo="descrizione"]', 'Gocciola sul pavimento.');
        await clic('[data-dove="altro"]');
        expect(spento()).toBe(true);
        await scrivi(CAMPO, '   ');
        expect(spento()).toBe(true);
        await scrivi(CAMPO, 'locale caldaia');
        expect(spento()).toBe(false);
    });

    test('con «Altro» manda il testo; con un\'altra parte non lo manda', async () => {
        await apri();
        await scrivi('input[data-campo="titolo"]', 'Perde il tubo della caldaia centrale');
        await scrivi('textarea[data-campo="descrizione"]', 'Gocciola sul pavimento.');
        await clic('[data-dove="altro"]');
        await scrivi(CAMPO, '  locale caldaia ');
        await clic('button[data-azione="manda"]');
        expect(richieste.manda.mock.calls[0][1]).toMatchObject({ dove: 'altro', dove_altro: 'locale caldaia' });

        richieste.manda.mock.calls[0][2].onFinish();
        richieste.manda.mockReset();
        await aspetta();
        await clic('[data-dove="cortile"]');
        await clic('button[data-azione="manda"]');
        const dati = richieste.manda.mock.calls[0][1];
        expect(dati.dove).toBe('cortile');
        expect('dove_altro' in dati).toBe(false);
    });

    test('l\'errore del server si legge sotto il campo', async () => {
        await apri();
        await scrivi('input[data-campo="titolo"]', 'Perde il tubo');
        await scrivi('textarea[data-campo="descrizione"]', 'Gocciola.');
        await clic('[data-dove="altro"]');
        await scrivi(CAMPO, 'locale caldaia');
        await clic('button[data-azione="manda"]');
        richieste.manda.mock.calls[0][2].onError({ dove_altro: 'Il campo dove, a parole è obbligatorio.' });
        await aspetta();
        expect(q('[data-errore="dove-altro"]')!.textContent).toContain('dove, a parole');
    });

    test('riaperta con un testo già scritto riparte da quello', async () => {
        await apri({ titolo: 'Perde il tubo', descrizione: 'Gocciola.', dove: 'altro', dove_altro: 'locale caldaia', pubblica: false });
        expect((q(CAMPO) as HTMLInputElement).value).toBe('locale caldaia');
    });

    test('il campo è l\'ultimo del gruppo «Dove», dopo le righe d\'aiuto', async () => {
        await apri();
        await clic('[data-dove="altro"]');
        const gruppo = q('[data-gruppo="dove"]')!;
        const figli = [...gruppo.children].map((e) => e.getAttribute('data-gruppo') ?? e.tagName.toLowerCase());
        expect(figli[figli.length - 1]).toBe('dove-altro');
        const aiuto = gruppo.textContent!.indexOf('portale.segnalazioni.finestra.aiuto_dove');
        expect(aiuto).toBeGreaterThan(-1);
        expect(aiuto).toBeLessThan(gruppo.textContent!.indexOf('portale.segnalazioni.finestra.dove_altro_etichetta'));
    });

    test('l\'asterisco rosso dello studio sui campi obbligatori (decisione 1607): «Che cosa succede», «Dove» e, con «Altro», «Dove, a parole»; né «Le foto», né «È urgente?», né chi la vede', async () => {
        const asterisco = (gruppo: string) => {
            const titolo = q(`[data-gruppo="${gruppo}"]`)!.querySelector('h3, label');
            const segno = titolo?.querySelector('span[aria-hidden="true"]');
            return segno?.textContent === '*' && segno.className.includes('text-destructive');
        };
        await apri();
        expect(asterisco('che-cosa')).toBe(true);
        expect(asterisco('dove')).toBe(true);
        expect(asterisco('foto')).toBe(false);
        expect(asterisco('urgente')).toBe(false);
        expect(asterisco('chi')).toBe(false);
        await clic('[data-dove="altro"]');
        expect(asterisco('dove-altro')).toBe(true);
    });

    test('«Altro» scelto e il campo vuoto: niente riga grigia sotto il campo, l\'asterisco dice già che va scritto; nessun errore finché non si manda', async () => {
        await apri();
        await clic('[data-dove="altro"]');
        expect(q('[data-aiuto="dove-altro"]')).toBeNull();
        expect(q('[data-errore="dove-altro"]')).toBeNull();
        expect(document.body.textContent).not.toContain('dove_altro_aiuto');
    });
});
