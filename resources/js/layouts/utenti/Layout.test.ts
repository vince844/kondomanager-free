// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le schede della sezione «Utenti e accessi» (decisione 950 (3)): si vedono solo quelle che il server manda nella prop
 * `schede`, cioè quelle che chi guarda può aprire, ognuna con il suo numero.
 *
 * Prima la barra sceglieva da sé: «Ruoli» solo all'amministratore (Coda 258, decisione 134.1), «Permessi» e «Inviti»
 * sempre, e chi non poteva aprire i permessi riceveva «non autorizzato». La regola ora è una sola, quella del server
 * (`SchedeDellaSezioneUtenti`, provata in `tests/Feature/Users/SchedeDellaSezioneUtentiTest.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

const pagina = vi.hoisted(() => ({ schede: {} as Record<string, number> | undefined }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { schede: pagina.schede, flash: {} } }),
}));

const Layout = (await import('./Layout.vue')).default;

function schede(dalServer: Record<string, number> | undefined) {
    pagina.schede = dalServer;
    const barra = shallowMount(Layout, { props: { titolo: 'Utenti' } }).findComponent({ name: 'NavSezione' });

    return barra.exists() ? (barra.props('items') as { href: string; badge: string }[]).map((v) => [v.href, v.badge]) : [];
}

describe('le schede della sezione «Utenti e accessi» (decisione 950 (3))', () => {
    test("l'amministratore vede le quattro schede, ognuna con il suo numero", () => {
        expect(schede({ utenti: 15, ruoli: 5, permessi: 89, inviti: 1 })).toEqual([
            ['/utenti', '15'],
            ['/ruoli', '5'],
            ['/permessi', '89'],
            ['/inviti', '1'],
        ]);
    });

    test('il collaboratore non vede «Ruoli»; chi non apre i permessi non vede «Permessi»', () => {
        expect(schede({ utenti: 15, permessi: 89, inviti: 1 }).map(([href]) => href)).toEqual(['/utenti', '/permessi', '/inviti']);
        expect(schede({ utenti: 15, inviti: 0 }).map(([href]) => href)).toEqual(['/utenti', '/inviti']);
    });

    test('una scheda con zero elementi si vede, con lo zero', () => {
        expect(schede({ utenti: 3, inviti: 0 })).toContainEqual(['/inviti', '0']);
    });

    test('senza schede dal server la barra non c\'è', () => {
        expect(schede(undefined)).toEqual([]);
    });

    test('sul telefono le schede sono la barra fissa in basso, con lo spazio sotto la pagina (decisione 1464)', () => {
        pagina.schede = { utenti: 15, ruoli: 5, permessi: 89, inviti: 1 };
        const w = shallowMount(Layout, { props: { titolo: 'Utenti' } });
        expect(w.findComponent({ name: 'NavSezione' }).props('inBassoSulTelefono')).toBe(true);
        expect(w.find('[data-spazio-barra-in-basso]').classes()).toEqual(expect.arrayContaining(['md:hidden']));
    });
});
