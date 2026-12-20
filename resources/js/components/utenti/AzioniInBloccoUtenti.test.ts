// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'elenco degli utenti (decisione 952): ognuno c'è solo con il suo permesso e
 * se fra gli scelti qualcuno lo riceverebbe; «Esporta CSV» c'è sempre; «Elimina» in blocco non c'è.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: [], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const AzioniInBloccoUtenti = (await import('./AzioniInBloccoUtenti.vue')).default;

const utente = (id: number, altro: Record<string, unknown> = {}) => ({
    id, name: `U${id}`, email: `u${id}@example.com`, suspended_at: null, email_verified_at: null, last_login_at: null,
    roles: [], permissions: [], is_self: false, is_ultimo_amministratore: false, gestibile: true, ...altro,
});

const monta = (scelte: unknown[], inCorso = false) =>
    mount(AzioniInBloccoUtenti, { props: { scelte: scelte as never, urlEsporta: '/admin/utenti/esporta-in-blocco?ids[0]=1', inCorso } });
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco'));

beforeEach(() => {
    chiGuarda.permessi = [Permission.SUSPEND_USERS, Permission.EDIT_USERS];
});

describe('AzioniInBloccoUtenti', () => {
    test('sospendi, riattiva, accesso ed esporta, quando gli scelti li ricevono; niente elimina', () => {
        const w = monta([utente(1), utente(2, { suspended_at: '2026-11-01', last_login_at: '2026-11-02' })]);

        expect(pulsanti(w)).toEqual(['sospendi', 'riattiva', 'accesso', 'esporta']);
        expect(w.get('[data-azione-blocco="esporta"]').attributes('href')).toBe('/admin/utenti/esporta-in-blocco?ids[0]=1');
    });

    test('un pulsante sparisce quando nessuno degli scelti lo riceverebbe', () => {
        expect(pulsanti(monta([utente(1, { last_login_at: '2026-11-02' })]))).toEqual(['sospendi', 'esporta']);
        expect(pulsanti(monta([utente(1, { is_self: true })]))).toEqual(['esporta']);
        expect(pulsanti(monta([utente(1, { gestibile: false })]))).toEqual(['esporta']);
    });

    test('senza «Sospendi utenti» niente sospendi e riattiva; senza «Modifica utenti» niente accesso', () => {
        const scelte = [utente(1), utente(2, { suspended_at: '2026-11-01' })];

        chiGuarda.permessi = [Permission.EDIT_USERS];
        expect(pulsanti(monta(scelte))).toEqual(['accesso', 'esporta']);

        chiGuarda.permessi = [Permission.SUSPEND_USERS];
        expect(pulsanti(monta(scelte))).toEqual(['sospendi', 'riattiva', 'esporta']);
    });

    test('il clic manda l\'evento; mentre una richiesta è in corso i pulsanti sono spenti', async () => {
        const w = monta([utente(1), utente(2, { suspended_at: '2026-11-01' })]);
        await w.get('[data-azione-blocco="sospendi"]').trigger('click');
        await w.get('[data-azione-blocco="riattiva"]').trigger('click');
        await w.get('[data-azione-blocco="accesso"]').trigger('click');

        expect(Object.keys(w.emitted())).toEqual(expect.arrayContaining(['sospendi', 'riattiva', 'accesso']));
        expect(monta([utente(1)], true).get('[data-azione-blocco="sospendi"]').attributes('disabled')).toBeDefined();
    });
});
