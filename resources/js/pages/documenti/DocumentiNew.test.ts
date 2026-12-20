// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Carica documento» nell'archivio dello studio (decisioni 927 e 933).
 *
 * - Il nome si propone dal nome del file, senza «.pdf», solo finché nessuno l'ha scritto.
 * - Un file che non è PDF si ferma qui, con il messaggio del server (`mimes:pdf`).
 * - «+ Nuova» crea una categoria e la aggiunge a quelle scelte: per nome, e fra due uguali la più recente.
 * - Il caricamento va alla rotta della creazione con il modulo di sempre.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { nextTick } from 'vue';
import { shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true }),
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })), post: vi.fn() } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const DocumentiNew = (await import('./DocumentiNew.vue')).default;

function monta(categories = [{ id: 3, name: 'Verbali' }]) {
    return shallowMount(DocumentiNew, {
        props: { limiteFile: '20 MB', condomini: [], categories, anagrafiche: [] } as never,
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

type Stato = {
    form: Record<string, unknown> & { errors: Record<string, string> };
    registraFile: (f: File) => void;
    categoriaCreata: (nome: string) => void;
    submit: () => void;
};
const stato = (pagina: ReturnType<typeof monta>) => (pagina.vm as unknown as { $: { setupState: Stato } }).$.setupState;

const pdf = (nome: string) => new File(['%PDF-1.4'], nome, { type: 'application/pdf' });

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('Carica documento — il file e il nome', () => {
    test('il nome si propone dal file, senza «.pdf», solo se è vuoto', () => {
        const s = stato(monta());
        s.registraFile(pdf('Verbale assemblea 14-05-2026.PDF'));
        expect(s.form.name).toBe('Verbale assemblea 14-05-2026');

        s.form.name = 'Scritto a mano';
        s.registraFile(pdf('altro.pdf'));
        expect(s.form.name).toBe('Scritto a mano');
    });

    test('un file che non è PDF non entra nel modulo', () => {
        const pagina = monta();
        const s = stato(pagina);
        s.registraFile(new File(['x'], 'foto.jpg', { type: 'image/jpeg' }));
        expect(s.form.file).toBeNull();
        expect(s.form.errors.file).toBe('documenti.dialogs.document_supported_types');
    });
});

describe('Carica documento — «+ Nuova» categoria', () => {
    test('la categoria creata si aggiunge a quelle scelte; fra due con lo stesso nome, la più recente', async () => {
        const pagina = monta([{ id: 3, name: 'Verbali' }, { id: 9, name: 'Tabelle' }, { id: 12, name: 'Tabelle' }]);
        const s = stato(pagina);
        s.form.categorie = [3];
        s.categoriaCreata('Tabelle');
        await nextTick();
        expect(s.form.categorie).toEqual([3, 12]);

        s.categoriaCreata('Tabelle');
        expect(s.form.categorie).toEqual([3, 12]);
    });
});

describe('Carica documento — l\'invio', () => {
    test('va alla rotta della creazione con il modulo di sempre', () => {
        const s = stato(monta());
        s.submit();
        const chiamata = vi.mocked(router.post).mock.calls.at(-1)!;
        expect(chiamata[0]).toBe('/documenti.store');
        expect(Object.keys(chiamata[1] as object).sort()).toEqual(
            ['anagrafiche', 'categorie', 'condomini_ids', 'description', 'file', 'is_published', 'name'],
        );
    });
});
