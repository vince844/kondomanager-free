// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { nextTick, reactive } from 'vue';

/** Le pagine delle assemblee chiedevano `flash` in ogni visita e nessuna lo mostrava: una delega rifiutata non diceva perché. */
const finto = vi.hoisted(() => ({ page: null as unknown as { props: { flash?: { message?: { message: string; type: string } | null } } },
    ascolta: {} as Record<string, ((e: unknown) => void) | undefined> }));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => finto.page,
    router: { on: (nome: string, f: (e: unknown) => void) => { finto.ascolta[nome] = f; return () => { finto.ascolta[nome] = undefined; }; } },
}));

import EsitoDellaPagina from '@/components/assemblee/EsitoDellaPagina.vue';

let w: VueWrapper | null = null;
beforeEach(() => { vi.useFakeTimers(); finto.page = reactive({ props: { flash: { message: null } } }); });
afterEach(() => { w?.unmount(); w = null; vi.useRealTimers(); });
const testo = () => w!.text();
async function arriva(only: string[] | undefined, messaggio?: { message: string; type: string } | null) {
    finto.ascolta.start?.({ detail: { visit: { only } } });
    if (messaggio !== undefined) finto.page.props.flash!.message = messaggio;
    finto.ascolta.success?.({});
    await nextTick();
}

describe('l\'esito del server nelle pagine delle assemblee', () => {
    test('senza messaggio niente; con il motivo di una delega rifiutata il rosso, e resta', async () => {
        w = mount(EsitoDellaPagina);
        expect(testo()).toBe('');
        await arriva(['sala', 'passi', 'flash'], { message: 'Delega rifiutata: supera il quinto.', type: 'error' });
        expect(testo()).toBe('Delega rifiutata: supera il quinto.');
        await vi.advanceTimersByTimeAsync(60000);
        expect(testo()).toBe('Delega rifiutata: supera il quinto.');
        expect(w.get('[data-testid="esito-del-server"]').classes()).toContain('sticky');
    });

    test('«Salvato.» si chiude da solo, e si riaccende al salvataggio dopo anche se Inertia tiene lo stesso oggetto', async () => {
        w = mount(EsitoDellaPagina);
        const salvato = { message: 'Salvato.', type: 'success' };
        await arriva(['assemblea', 'flash'], salvato);
        expect(testo()).toBe('Salvato.');
        await vi.advanceTimersByTimeAsync(7000);
        expect(testo()).toBe('');
        // Una ricarica che non chiede `flash` (il diario, i passi dopo una stampa) non lo riaccende.
        await arriva(['diario']);
        expect(testo()).toBe('');
        await arriva(['assemblea', 'flash']);
        expect(testo()).toBe('Salvato.');
    });

    test('una visita intera senza messaggio lo toglie; tolto il componente, non ascolta più', async () => {
        w = mount(EsitoDellaPagina);
        await arriva(undefined, { message: 'Riga annullata: resta nel registro, con il perché.', type: 'success' });
        expect(testo()).toBe('Riga annullata: resta nel registro, con il perché.');
        await arriva([], null);
        expect(testo()).toBe('');
        w.unmount();
        w = null;
        expect(finto.ascolta).toEqual({ start: undefined, success: undefined });
    });
});
