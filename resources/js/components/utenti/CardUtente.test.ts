// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card di un utente (decisione 950): il menu «…» offre solo ciò che il server accetterebbe.
 *
 * Sono le regole che prima fissavano `components/users/DataTableRowActions.test.ts` (il menu della riga) e
 * `components/users/columns.test.ts` (lo scudo della verifica), portate sulla card:
 * - la portata (Coda 258, decisioni 134.1 e 136.1): fuori portata il menu non c'è;
 * - il permesso della rotta (decisione 136.3): «Modifica», «Invia di nuovo l'accesso» e la verifica chiedono «Modifica
 *   utenti», sospendere e riattivare «Sospendi utenti», eliminare «Elimina utenti»;
 * - le guardie (Coda 399): sulla propria riga e su quella dell'ultimo amministratore attivo niente sospensione,
 *   eliminazione, nuovo accesso né verifica tolta; la verifica si rimette sempre;
 * - la verifica e la sospensione chiedono anche le card (`stats`, Coda 416).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const inertia = vi.hoisted(() => ({ put: vi.fn() }));
const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), put: inertia.put, post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { roles: ['Segreteria'], get permissions() { return chiGuarda.permessi; } } } },
    }),
}));

const route = (nome: string, parametro?: unknown) => `/${nome}${parametro !== undefined ? `/${typeof parametro === 'object' ? JSON.stringify(parametro) : parametro}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardUtente = (await import('./CardUtente.vue')).default;

const TUTTI = ['Modifica utenti', 'Sospendi utenti', 'Elimina utenti'];
const passa = { template: '<div><slot /></div>' };

function monta(utente: Record<string, unknown> = {}) {
    return mount(CardUtente, {
        props: {
            utente: {
                id: 5, name: 'Anna Bianchi', email: 'Anna@Example.com', suspended_at: null, email_verified_at: '2026-10-01',
                last_login_at: null, is_self: false, is_ultimo_amministratore: false, gestibile: true,
                roles: ['collaboratore'], permissions: [{ name: 'Crea utenti' }, { name: 'Visualizza utenti' }], anagrafica: null,
                ...utente,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuContent: passa,
                DropdownMenuTrigger: passa,
                DropdownMenuSeparator: true,
                DropdownMenuItem: { emits: ['select'], template: '<div class="voce" v-bind="$attrs" @click="$emit(\'select\')"><slot /></div>', inheritAttrs: false },
                Button: { template: '<button><slot /></button>' },
                Link: { props: ['href'], template: '<a :href="href" v-bind="$attrs"><slot /></a>' },
            },
        },
    });
}

/** Le voci del menu, con la loro chiave: `modifica`, `sospendi` o `riattiva`, `reinvita`, `verifica`, `elimina`. */
function voci(utente: Record<string, unknown> = {}): string[] {
    return monta(utente).findAll('[data-azione-menu]').map((v) => v.attributes('data-azione-menu') as string);
}

beforeEach(() => {
    chiGuarda.permessi = [...TUTTI];
    inertia.put.mockClear();
});

describe('la card mostra chi è l\'utente', () => {
    test('le iniziali, il ruolo con la maiuscola, l\'email in minuscolo, «Mai entrato» e il numero dei permessi', () => {
        const card = monta();

        expect(card.text()).toContain('AB');
        expect(card.get('[data-ruolo]').text()).toBe('Collaboratore');
        expect(card.text()).toContain('anna@example.com');
        expect(card.get('[data-ultimo-accesso]').text()).toBe('Mai entrato');
        expect(card.get('[data-azione="permessi-utente"]').text()).toBe('2 permessi');
    });

    test('il giorno della registrazione sta accanto all\'ultimo accesso; senza, non resta né la parola né il punto', () => {
        expect(monta({ registrato_il: '2025-03-19' }).get('[data-registrazione]').text()).toMatch(/^Registrazione\s*19\/03\/2025$/);

        const senza = monta({ registrato_il: null });
        expect(senza.find('[data-registrazione]').exists()).toBe(false);
        expect(senza.text()).not.toMatch(/·\s*·/);
    });

    test('«Nessun ruolo», «Tu», «Sospeso» ed «Email da verificare» quando servono', () => {
        const card = monta({ roles: [], is_self: true, suspended_at: '2026-11-01', email_verified_at: null });

        expect(card.find('[data-ruolo-assente]').exists()).toBe(true);
        expect(card.find('[data-tu]').exists()).toBe(true);
        expect(card.find('[data-stato-utente="sospeso"]').exists()).toBe(true);
        expect(card.find('[data-email-da-verificare]').exists()).toBe(true);
    });

    test('i badge stanno a destra, fra il nome e il menu, e non accanto al nome: prima lo stato con il pallino, poi «Tu» e il ruolo', () => {
        const card = monta({ roles: ['collaboratore', 'utente'], is_self: true, suspended_at: '2026-11-01', email_verified_at: null });
        const gruppo = card.get('[data-badge-utente]');

        // «Dettagli» del telefono chiude la riga dei badge (`md:hidden`): non è un badge.
        const badge = [...gruppo.element.children].filter((b) => !b.hasAttribute('data-cassetto-mobile-toggle'));
        expect(badge.map((b) => b.textContent?.trim())).toEqual(['Sospeso', 'Email da verificare', 'Tu', 'Collaboratore', 'Utente']);
        expect(badge.map((b) => b.querySelector('.rounded-full') !== null)).toEqual([true, true, false, false, false]);
        expect(gruppo.element.previousElementSibling?.textContent).toContain('Anna Bianchi');
        expect(gruppo.element.nextElementSibling?.querySelector('[data-azione="menu-utente"]')).not.toBeNull();
        // Sul telefono vanno in una riga loro, sotto.
        expect(gruppo.classes()).toEqual(expect.arrayContaining(['order-last', 'basis-full', 'md:order-none', 'md:justify-end']));
    });

    test('sul telefono la striscia sta in un cassetto che si apre con «Dettagli», in fondo alla riga dei badge', async () => {
        const card = monta({ anagrafica: { id: 9, nome: 'Cecilia Angeli' } });
        const dettagli = card.get('[data-badge-utente] [data-cassetto-mobile-toggle]');

        expect(dettagli.classes()).toEqual(expect.arrayContaining(['ml-auto', 'md:hidden']));
        expect(card.get('[data-striscia]').classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        expect(card.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);

        await dettagli.trigger('click');
        const cassetto = card.get('[data-cassetto-mobile-contenuto]');
        expect(dettagli.attributes('aria-expanded')).toBe('true');
        expect(cassetto.get('[data-cassetto-voce="ultimo-accesso"]').text()).toContain('Mai entrato');
        expect(cassetto.get('[data-cassetto-voce="permessi"]').text()).toContain('2 permessi');
        expect(cassetto.get('[data-cassetto-voce="anagrafica"]').text()).toContain('Cecilia Angeli');

        await cassetto.get('[data-cassetto-voce="permessi"] button').trigger('click');
        expect(card.emitted('permessi')?.[0]?.[0]).toMatchObject({ id: card.props('utente').id });
    });

    test('il numero dei permessi apre la finestra dei permessi di questo utente', async () => {
        const card = monta();
        await card.get('[data-azione="permessi-utente"]').trigger('click');

        expect((card.emitted('permessi')?.[0]?.[0] as { id: number }).id).toBe(5);
    });

    test('l\'anagrafica associata c\'è, oppure «Nessuna anagrafica»', () => {
        expect(monta({ anagrafica: { id: 9, nome: 'Cecilia Angeli' } }).get('[data-anagrafica-utente]').text()).toBe('Cecilia Angeli');
        expect(monta().get('[data-anagrafica-utente]').text()).toBe('Nessuna anagrafica');
    });
});

describe('i comandi seguono la portata (Coda 258, decisioni 134.1 e 136.1)', () => {
    test('nella portata il menu offre modificare, sospendere, rimandare l\'accesso, la verifica ed eliminare', () => {
        expect(voci()).toEqual(['modifica', 'sospendi', 'reinvita', 'verifica', 'elimina']);
    });

    test('fuori portata il menu non offre niente, nemmeno «Modifica», e non compare', () => {
        const card = monta({ gestibile: false });

        expect(card.find('.menu').exists()).toBe(false);
        expect(card.find('[data-azione="apri-utente"]').exists()).toBe(false);
    });

    test('un account sospeso offre «Riattiva» nella portata, e niente fuori', () => {
        expect(voci({ suspended_at: '2026-11-01' })).toContain('riattiva');
        expect(voci({ suspended_at: '2026-11-01', gestibile: false })).toEqual([]);
    });
});

describe('ogni comando chiede il permesso della sua rotta (decisione 136.3)', () => {
    test('senza «Modifica utenti» niente «Modifica», nuovo accesso né verifica', () => {
        chiGuarda.permessi = ['Sospendi utenti', 'Elimina utenti'];

        expect(voci()).toEqual(['sospendi', 'elimina']);
    });

    test('con il solo «Modifica utenti» il menu offre «Modifica», il nuovo accesso e la verifica', () => {
        chiGuarda.permessi = ['Modifica utenti'];

        expect(voci()).toEqual(['modifica', 'reinvita', 'verifica']);
    });

    test('con i soli permessi di vedere gli utenti il menu non compare', () => {
        chiGuarda.permessi = ['Visualizza utenti'];

        expect(monta().find('.menu').exists()).toBe(false);
    });
});

describe('le guardie della propria riga e dell\'ultimo amministratore (Coda 399)', () => {
    test('sulla propria riga resta solo «Modifica»', () => {
        expect(voci({ is_self: true })).toEqual(['modifica']);
    });

    test('sulla riga dell\'ultimo amministratore attivo resta solo «Modifica»', () => {
        expect(voci({ is_ultimo_amministratore: true })).toEqual(['modifica']);
    });

    test('sulla propria riga un\'email da verificare si può segnare come verificata', () => {
        expect(voci({ is_self: true, email_verified_at: null })).toEqual(['modifica', 'verifica']);
    });
});

describe('la verifica dell\'email e la sospensione (Coda 416)', () => {
    test('togliere la verifica chiede la riga, le card e il messaggio', async () => {
        const card = monta();
        expect(card.get('[data-azione-menu="verifica"]').text()).toBe('Togli la verifica dell’email');

        await card.get('[data-azione-menu="verifica"]').trigger('click');

        expect(inertia.put).toHaveBeenCalledTimes(1);
        expect(inertia.put.mock.calls[0][0]).toBe('/utenti.toggle-verification/5');
        expect(inertia.put.mock.calls[0][2]).toMatchObject({ only: ['users', 'stats', 'meta', 'flash'] });
    });

    test('un\'email da verificare offre «Segna l\'email come verificata»', () => {
        expect(monta({ email_verified_at: null }).get('[data-azione-menu="verifica"]').text()).toBe('Segna l’email come verificata');
    });

    test('sospendere e riattivare chiedono anche le card', async () => {
        await monta().get('[data-azione-menu="sospendi"]').trigger('click');
        await monta({ suspended_at: '2026-11-01' }).get('[data-azione-menu="riattiva"]').trigger('click');

        expect(inertia.put.mock.calls.map((c) => c[0])).toEqual(['/utenti.suspend/5', '/utenti.unsuspend/5']);
        expect(inertia.put.mock.calls.every((c) => (c[2] as { only: string[] }).only.includes('stats'))).toBe(true);
    });

    test('rimandare l\'accesso ed eliminare chiedono la conferma alla pagina', async () => {
        const card = monta();
        await card.get('[data-azione-menu="reinvita"]').trigger('click');
        await card.get('[data-azione-menu="elimina"]').trigger('click');

        expect(card.emitted('reinvita')).toHaveLength(1);
        expect(card.emitted('elimina')).toHaveLength(1);
        expect(inertia.put).not.toHaveBeenCalled();
    });
});

describe('la casella delle azioni in blocco (decisione 952)', () => {
    test('c\'è solo dove la pagina sceglie; il clic chiede di scegliere la card', async () => {
        const card = monta();
        expect(card.find('[data-scegli]').exists()).toBe(false);

        await card.setProps({ sceglibile: true });
        await card.get('[data-scegli]').trigger('click');

        expect(card.emitted('scegli')).toEqual([[expect.objectContaining({ id: 5 })]]);
        expect(card.get('[data-scegli]').attributes('aria-label')).toBe('Seleziona Anna Bianchi');
    });

    test('la card scelta ha la casella piena e il bordo scuro', async () => {
        const card = monta();
        await card.setProps({ sceglibile: true, scelto: true });

        expect(card.get('[data-scegli]').attributes('aria-pressed')).toBe('true');
        expect(card.get('article').classes()).toContain('border-foreground/40');
    });
});
