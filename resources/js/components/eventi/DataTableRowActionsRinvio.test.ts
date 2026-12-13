// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1027 (decisione 1279): la finestra di conferma di «Elimina» nell'agenda. Per un compito rimandato con «Ricordamelo» (`rinvio_del_compito` dalla pagina)
 * dice la cosa vera: si toglie solo il rinvio, e il compito torna nell'Action inbox al suo giorno. Per un evento normale resta quella di sempre.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { delete: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ hasPermission: () => true, generateRoute: (n: string) => `admin.${n}` }),
}));
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const DataTableRowActions = (await import('@/components/eventi/DataTableRowActions.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apriLaConferma(evento: Record<string, unknown>): Promise<string> {
    w = mount(DataTableRowActions, { props: { evento: { id: 5, title: 'Emetti la rata n. 3', recurrence_id: null, occurs: null, ...evento } as never }, attachTo: document.body });
    // La finestra di conferma si apre dalla voce «Elimina» del menu: lo stato è interno, si apre come lo fa il menu.
    (w.vm as unknown as { $: { setupState: { isAlertOpen: boolean } } }).$.setupState.isAlertOpen = true;
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));

    return document.body.textContent ?? '';
}

describe('la finestra di «Elimina» nell\'agenda', () => {
    test('un compito rimandato dice che si toglie solo il rinvio, con il giorno a cui torna', async () => {
        const testo = await apriLaConferma({ rinvio_del_compito: { torna_il: '10/01/2027' } });
        expect(testo).toContain('Togliere il rinvio di questo compito?');
        expect(testo).toContain('Eliminarlo toglie solo il rinvio: il compito torna nell\'Action inbox, al 10/01/2027.');
        expect(testo).not.toContain('Eliminerà l\'evento definitivamente');
        expect(testo).toContain('Togli il rinvio');
        expect(testo).not.toContain('Continua');
    });

    test('B2: se il giorno del compito è stato cambiato dopo il rinvio, la finestra dice che resta quello scelto', async () => {
        const testo = await apriLaConferma({ rinvio_del_compito: { torna_il: '15/02/2027', cambiato: true } });
        expect(testo).toContain('Eliminarlo toglie solo il rinvio: il giorno del compito l\'hai cambiato dopo, e il compito resta nell\'Action inbox al 15/02/2027.');
        expect(testo).not.toContain('il compito torna nell\'Action inbox');
    });

    test('B3 e B4: «Togli il rinvio» manda `solo_rinvio` e rilegge anche il numero dell\'Inbox; un evento normale no', async () => {
        const cancella = router.delete as unknown as ReturnType<typeof vi.fn>;
        for (const [evento, soloRinvio] of [[{ rinvio_del_compito: { torna_il: '10/01/2027' } }, true], [{ rinvio_del_compito: null }, false]] as const) {
            cancella.mockClear();
            await apriLaConferma(evento);
            const s = (w!.vm as unknown as { $: { setupState: { eventoID: number | null; deleteEvento: () => void } } }).$.setupState;
            s.eventoID = 5;
            s.deleteEvento();
            const [, opzioni] = cancella.mock.calls[0] as [string, { only: string[]; data: Record<string, unknown> }];
            expect(opzioni.only).toContain('inbox_count');
            expect('solo_rinvio' in opzioni.data).toBe(soloRinvio);
            w?.unmount();
            w = null;
            document.body.innerHTML = '';
        }
    });

    test('un evento normale resta com\'era', async () => {
        const testo = await apriLaConferma({ rinvio_del_compito: null });
        expect(testo).toContain('Sei sicuro di voler eliminare questo evento?');
        expect(testo).toContain('Eliminerà l\'evento definitivamente');
        expect(testo).not.toContain('toglie solo il rinvio');
    });
});
