// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menù di una riga dell'elenco anagrafiche (`RigaAnagraficaStudio.vue`) offre solo ciò che il server accetterebbe
 * (decisioni 137 e 138.1 — stessi 8 casi di `DataTableRowActions.test.ts` sul componente nuovo):
 * - «Modifica» chiede «Modifica anagrafiche»;
 * - «Elimina» chiede «Elimina anagrafiche»;
 * - il collaboratore di serie vede «Modifica» e non «Elimina»;
 * - chi ha la sola consultazione, o solo «Crea anagrafiche», o solo i permessi degli utenti, non vede alcun menù.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}/${parametri?.anagrafica ?? parametri?.id ?? parametri?.condominio ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const RigaAnagraficaStudio = (await import('./RigaAnagraficaStudio.vue')).default;

/** I permessi del collaboratore di serie (`App\Enums\Role::COLLABORATORE->permissions()`), come li manda il server. */
const COLLABORATORE = [
    'Accesso pannello amministratore', 'Crea utenti', 'Modifica utenti', 'Visualizza utenti', 'Crea anagrafiche',
    'Modifica anagrafiche', 'Visualizza anagrafiche', 'Crea condomini', 'Modifica condomini', 'Visualizza condomini',
    'Crea comunicazioni', 'Pubblica comunicazioni', 'Modifica comunicazioni', 'Visualizza comunicazioni', 'Commenta comunicazioni',
    'Pubblica commenti comunicazioni', 'Modifica commenti comunicazioni', 'Visualizza commenti comunicazioni', 'Crea segnalazioni',
    'Pubblica segnalazioni', 'Modifica segnalazioni', 'Visualizza segnalazioni', 'Commenta segnalazioni', 'Modifica commenti segnalazioni',
    'Pubblica commenti segnalazioni', 'Visualizza commenti segnalazioni', 'Visualizza documenti archivio', 'Crea documenti archivio',
    'Modifica documenti archivio', 'Pubblica documenti archivio', 'Approva documenti archivio', 'Visualizza scadenze in agenda',
    'Crea scadenza in agenda', 'Modifica scadenza in agenda', 'Pubblica scadenze in agenda', 'Approva scadenze in agenda',
];
const ANAGRAFICHE = ['Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'];

function monta(extra: Record<string, unknown> = {}) {
    return mount(RigaAnagraficaStudio, {
        props: {
            anagrafica: {
                id: 7,
                nome: 'Mario Rossi',
                indirizzo: 'Via Roma 1',
                condomini: [],
                ...extra,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuLabel: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce"><slot /></div>' },
                Popover: { template: '<div><slot /></div>' },
                PopoverTrigger: { template: '<div><slot /></div>' },
                PopoverContent: { template: '<div><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

/** Voci del primo menù (riga desktop; la card mobile replica esattamente lo stesso set). */
function voci(): string {
    const primoMenu = monta().find('.menu');
    if (!primoMenu.exists()) return '';
    return primoMenu.findAll('.voce').map((voce) => voce.text().trim()).join('|');
}

beforeEach(() => {
    chiGuarda.ruoli = ['amministratore'];
    chiGuarda.permessi = ['Accesso pannello amministratore', ...ANAGRAFICHE];
});

describe('RigaAnagraficaStudio — ogni comando del menù chiede il permesso della sua azione (decisioni 137 e 138.1)', () => {
    test('con i quattro permessi delle anagrafiche il menù offre «Modifica» ed «Elimina», come prima', () => {
        const riga = monta();

        expect(voci()).toBe('anagrafiche.actions.edit_resident|anagrafiche.actions.delete_resident');
        expect(riga.find('.menu a').attributes('href')).toBe('/admin.anagrafiche.edit/7');
    });

    test('decisione 138 — il collaboratore di serie vede «Modifica» e non «Elimina» nel menù della riga', () => {
        chiGuarda.ruoli = ['collaboratore'];
        chiGuarda.permessi = [...COLLABORATORE];

        expect(voci()).toBe('anagrafiche.actions.edit_resident');
    });

    test('decisione 138 — il collaboratore di serie non ha «Elimina» fra le voci del menù', () => {
        chiGuarda.ruoli = ['collaboratore'];
        chiGuarda.permessi = [...COLLABORATORE];
        const riga = monta({ nome: 'Da eliminare' });

        expect(riga.find('.menu').text()).toContain('anagrafiche.actions.edit_resident');
        expect(riga.find('.menu').text()).not.toContain('anagrafiche.actions.delete_resident');
    });

    test('con la sola consultazione il menù non offre niente, e non compare', () => {
        chiGuarda.ruoli = ['Consultazione'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
        const riga = monta();

        expect(riga.findAll('.voce')).toHaveLength(0);
        expect(riga.find('.menu').exists()).toBe(false);
        expect(riga.find('[data-azione="menu-riga"]').exists()).toBe(false);
        expect(riga.find('[data-azione="menu-riga-mobile"]').exists()).toBe(false);
    });

    test('con «Elimina anagrafiche» senza «Modifica anagrafiche» il menù offre solo «Elimina»', () => {
        chiGuarda.ruoli = ['Archivio'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Elimina anagrafiche'];

        expect(voci()).toBe('anagrafiche.actions.delete_resident');
    });

    test('decisione 138 — «Crea anagrafiche» senza «Modifica anagrafiche» non basta per «Modifica»: nessun comando, e il menù non compare', () => {
        chiGuarda.ruoli = ['Inserimento'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche'];
        const riga = monta();

        expect(riga.findAll('.voce')).toHaveLength(0);
        expect(riga.find('.menu').exists()).toBe(false);
    });

    test('decisione 138 — con «Crea» ed «Elimina anagrafiche» senza «Modifica anagrafiche» il menù offre solo «Elimina»', () => {
        chiGuarda.ruoli = ['Inserimento'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Elimina anagrafiche'];

        expect(voci()).toBe('anagrafiche.actions.delete_resident');
    });

    test('«Modifica utenti» ed «Elimina utenti» non bastano: sono i permessi degli account, non delle anagrafiche', () => {
        chiGuarda.ruoli = ['Segreteria'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica utenti', 'Elimina utenti'];

        expect(monta().find('.menu').exists()).toBe(false);
    });

    test('senza condomìni associati mostra «Nessun condominio» (non «Nessuno stabile»)', () => {
        const riga = monta({ condomini: [] });

        expect(riga.text()).toContain('Nessun condominio');
        expect(riga.text()).not.toContain('Nessuno stabile');
    });
});
