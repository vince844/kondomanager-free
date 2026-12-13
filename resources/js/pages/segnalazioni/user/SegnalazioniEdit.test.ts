// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina di modifica di una segnalazione dal portale: che cosa manda.
 *
 * - Aperta e mandata senza toccare niente, il modulo manda i dati ricevuti, privata o no.
 * - Togliendo «privata», il corpo porta `is_private` falso: il server stacca allora il collegamento
 *   dell'autore, perché la segnalazione sia del condominio come la guida «Chi la vede» dice (Coda 304,
 *   `tests/Feature/Portale/AutoreTogliePrivataTest.php`).
 * - Dopo un salvataggio rifiutato il server rimanda la pagina, e «creata 5 minuti fa» può essere diventato «6 minuti fa»: ciò che si è scritto resta
 *   (Coda 1065). Chi non ha toccato niente vede i dati aggiornati, ogni volta.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 2, roles: ['utente'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/user/${p}`, generateRoute: (n: string) => `user.${n}`, hasRole: () => false, hasPermission: () => false,
    }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniEdit = (await import('./SegnalazioniEdit.vue')).default;

function segnalazione(campi: Record<string, unknown> = {}) {
    return {
        id: 9, subject: "Muffa nella camera «grande» dell'ingresso", description: "Prima riga\nseconda riga — con l'apostrofo",
        priority: 'alta', stato: 'in lavorazione', is_private: true, is_published: true, is_approved: false,
        condominio: { option: { value: 3, label: "Condominio L'Aurora" }, full: { nome: "Condominio L'Aurora" } },
        created_by: { user: { name: "Mario D'Angelo" } },
        ...campi,
    };
}

function monta(campi: Record<string, unknown> = {}) {
    return shallowMount(SegnalazioniEdit, {
        props: {
            segnalazione: segnalazione(campi) as never,
            condomini: [{ value: 3, label: "Condominio L'Aurora" }, { value: 4, label: 'Condominio Borea' }] as never,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

type Vm = { $: { setupState: { form: Record<string, unknown>; submit: () => void } } };
const stato = (pagina: ReturnType<typeof monta>) => (pagina.vm as unknown as Vm).$.setupState;

function corpoInviato(): { url: string; dati: Record<string, unknown> } {
    const chiamata = vi.mocked(router.put).mock.calls.at(-1);
    expect(chiamata, 'il modulo non ha chiamato router.put').toBeDefined();

    return { url: String(chiamata![0]), dati: chiamata![1] as Record<string, unknown> };
}

beforeEach(() => {
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.put).mockClear();
});

describe('SegnalazioniEdit del portale — che cosa manda', () => {
    test.each([
        ['privata', true],
        ['non privata', false],
    ])('aperta e mandata senza toccare niente (%s), il modulo manda i dati ricevuti', (_caso, privata) => {
        stato(monta({ is_private: privata })).submit();

        const { url, dati } = corpoInviato();
        expect(url).toBe('/user.segnalazioni.update');
        expect(dati).toEqual({
            subject: "Muffa nella camera «grande» dell'ingresso",
            description: "Prima riga\nseconda riga — con l'apostrofo",
            priority: 'alta',
            stato: 'in lavorazione',
            condominio_id: 3,
            is_private: privata,
        });
    });

    test('togliendo «privata», il corpo porta `is_private` falso e il resto com\'era', () => {
        const pagina = monta({ is_private: 1 });
        stato(pagina).form.is_private = false;

        stato(pagina).submit();

        expect(corpoInviato().dati).toMatchObject({ is_private: false, subject: "Muffa nella camera «grande» dell'ingresso", condominio_id: 3 });
    });
});

describe('SegnalazioniEdit del portale — quando il server rimanda la pagina', () => {
    test('dopo un errore, ciò che si è scritto resta anche se «creata 5 minuti fa» è cambiato', async () => {
        const pagina = monta({ created_at: '5 minuti fa' });
        Object.assign(stato(pagina).form, { subject: '', description: "L'acqua scende dal soffitto", condominio_id: 4, is_private: false });
        await flushPromises();
        stato(pagina).submit();

        await pagina.setProps({ segnalazione: segnalazione({ created_at: '6 minuti fa' }) as never });
        await flushPromises();
        stato(pagina).submit();

        expect(corpoInviato().dati).toEqual({
            subject: '', description: "L'acqua scende dal soffitto", priority: 'alta', stato: 'in lavorazione', condominio_id: 4, is_private: false,
        });
    });

    test('chi non ha toccato niente vede ogni aggiornamento, non solo il primo', async () => {
        const pagina = monta();
        await pagina.setProps({ segnalazione: segnalazione({ stato: 'aperta', is_private: false }) as never });
        await flushPromises();
        expect(stato(pagina).form).toMatchObject({ stato: 'aperta', is_private: false });

        await pagina.setProps({ segnalazione: segnalazione({ stato: 'chiusa', subject: 'Muffa, risolta', is_private: false }) as never });
        await flushPromises();
        expect(stato(pagina).form).toMatchObject({ stato: 'chiusa', subject: 'Muffa, risolta' });
    });

    test('chi scrive dopo un aggiornamento non perde niente a quello dopo', async () => {
        const pagina = monta();
        await pagina.setProps({ segnalazione: segnalazione({ stato: 'aperta' }) as never });
        await flushPromises();
        stato(pagina).form.description = 'Scritta dopo';
        await flushPromises();
        await pagina.setProps({ segnalazione: segnalazione({ stato: 'chiusa' }) as never });
        await flushPromises();

        expect(stato(pagina).form).toMatchObject({ description: 'Scritta dopo', stato: 'aperta' });
    });
});
