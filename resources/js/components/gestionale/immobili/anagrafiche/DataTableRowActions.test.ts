// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1245 — «Dissocia» su una riga che ha una storia (nata da un passaggio, o con quote emesse): il server la rifiuta e dice perché. Il pulsante della
 * finestra di conferma la chiude sempre al clic, quindi il motivo arrivava in una finestra già chiusa: chi dissociava non leggeva niente, e la riga
 * restava. La finestra si riapre con il motivo.
 *
 * La finestra è quella vera (`ConfirmDialog`, senza stub): con uno stub che non si chiude al clic la prova passava anche prima.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

const inertia = vi.hoisted(() => ({ delete: vi.fn(), conQuote: [] as number[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
    router: { delete: inertia.delete },
    usePage: () => ({ props: { anagraficheConQuoteEmesse: inertia.conQuote } }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));

(globalThis as unknown as { route: unknown }).route = (nome: string, parametri: Record<string, unknown>) => `/${nome}/${parametri?.titolarita ?? ''}`;

const DataTableRowActions = (await import('./DataTableRowActions.vue')).default;

const MOTIVO = 'Questa riga ha una storia: l\'ha aperta la vendita del 15 dicembre 2026. Per toglierla annulla quel passaggio.';

let pagina: VueWrapper;

function monta() {
    pagina = mount(DataTableRowActions, {
        attachTo: document.body,
        props: { anagrafica: { id: 5, nome: 'Bice Viola', pivot: { id: 41, tipologia: 'proprietario' } }, immobile: { id: 7 }, condominio: { id: 1 } } as never,
        global: {
            mocks: { route: (globalThis as unknown as { route: unknown }).route },
            stubs: {
                DropdownMenu: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuLabel: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div data-voce><slot /></div>' },
            },
        },
    });
}

const finestra = () => document.querySelector('[role="alertdialog"]');
const pulsante = (testo: string) => [...(finestra()?.querySelectorAll('button') ?? [])].find((b) => b.textContent?.trim() === testo) as HTMLButtonElement | undefined;

/** Il giro dell'amministratore: la voce «Dissocia» del menu, poi «Dissocia» nella finestra. */
async function dissocia() {
    await pagina.findAll('[data-voce]').find((v) => v.text().startsWith('Dissocia'))!.trigger('click');
    vi.advanceTimersByTime(250);
    await nextTick();
    await nextTick();
    pulsante('Dissocia')!.click();
    await nextTick();
    await nextTick();
}

beforeEach(() => {
    vi.useFakeTimers();
    inertia.delete.mockReset();
    monta();
});

afterEach(() => {
    pagina.unmount();
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('«Dissocia» rifiutato dal server', () => {
    test('la finestra si riapre con il motivo, e la conferma è spenta', async () => {
        inertia.delete.mockImplementation((_url: string, o: { onError: (e: Record<string, string>) => void; onFinish: () => void }) => {
            // La risposta arriva dopo che il clic ha chiuso la finestra.
            setTimeout(() => { o.onError({ titolarita: MOTIVO }); o.onFinish(); }, 300);
        });

        await dissocia();
        expect(inertia.delete).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(400);
        await nextTick();
        await nextTick();

        expect(finestra()).not.toBeNull();
        expect(finestra()!.textContent).toContain('La riga di Bice Viola non si cancella');
        expect(finestra()!.textContent).toContain(MOTIVO);
        expect(pulsante('Dissocia')?.disabled ?? true).toBe(true);
        expect(pulsante('Chiudi')).toBeDefined();
    });

    test('chiusa la finestra del rifiuto, la voce riparte dalla domanda', async () => {
        inertia.delete.mockImplementation((_url: string, o: { onError: (e: Record<string, string>) => void; onFinish: () => void }) => {
            setTimeout(() => { o.onError({ titolarita: MOTIVO }); o.onFinish(); }, 300);
        });
        await dissocia();
        vi.advanceTimersByTime(400);
        await nextTick();
        await nextTick();
        pulsante('Chiudi')!.click();
        await nextTick();
        await nextTick();

        await pagina.findAll('[data-voce]').find((v) => v.text().startsWith('Dissocia'))!.trigger('click');
        vi.advanceTimersByTime(250);
        await nextTick();
        await nextTick();
        expect(finestra()!.textContent).toContain('Dissociare Bice Viola da questa unità?');
        expect(pulsante('Dissocia')!.disabled).toBe(false);
    });

    test('se il server la cancella la finestra resta chiusa', async () => {
        inertia.delete.mockImplementation((_url: string, o: { onSuccess: () => void; onFinish: () => void }) => {
            setTimeout(() => { o.onSuccess(); o.onFinish(); }, 300);
        });
        await dissocia();
        vi.advanceTimersByTime(400);
        await nextTick();
        await nextTick();
        expect(finestra()).toBeNull();
    });
});
