// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda di un utente nella grafica nuova (decisione 950), montata con i dati che il server le manda (Coda 258,
 * decisioni 134.1 e 136.1), e i suoi permessi aggiuntivi come sono nel database (regole del core dalla 1.12.0-beta.16).
 *
 * Il server manda fra le opzioni del ruolo quelle che chi apre la scheda può assegnare **più il ruolo che l'utente ha
 * già**, e in `permissions` i soli permessi che chi apre può concedere e togliere. La scheda di un account fuori dalla
 * portata la apre solo l'amministratore (decisione 136.1), quindi la pagina arriva con `gestibile` vero; il ramo con
 * `gestibile` falso resta come difesa e si prova qui sotto.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

const chiApre = vi.hoisted(() => ({ roles: ['amministratore'] as string[], permissions: ['Visualizza utenti'] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        Head: { template: '<div />' },
        usePage: () => ({ props: { auth: { user: { id: 1, roles: chiApre.roles, permissions: chiApre.permissions } }, flash: {} } }),
    };
});
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ModificaUtente = (await import('./ModificaUtente.vue')).default;

const ruoloContabile = { id: 5, name: 'contabile', permissions: [{ id: 2, name: 'Gestisci impostazioni generali' }] };

/** Un account con un ruolo su misura e un permesso aggiuntivo (id 9) che il ruolo non dà. */
const contabile = {
    id: 7,
    name: "D'Àngelo «Contabile»",
    email: 'contabile@example.com',
    suspended_at: '',
    email_verified_at: '2026-10-01',
    anagrafica: { id: 31, nome: 'Studio Rossi' },
    roles: [ruoloContabile],
    permissions: [{ id: 9, name: 'Visualizza utenti', description: 'x' }],
};

/** Le opzioni del ruolo come le manda il server all'amministratore: tutti i ruoli, compreso quello dell'utente. */
const opzioniDellAmministratore = [
    { id: 1, name: 'amministratore', permissions: [] },
    { id: 3, name: 'collaboratore', permissions: [] },
    ruoloContabile,
    { id: 4, name: 'fornitore', permissions: [] },
    { id: 2, name: 'utente', permissions: [] },
];

const permessiDiChiApre = [{ id: 9, name: 'Visualizza utenti' }, { id: 12, name: 'Visualizza comunicazioni' }];

const passa = { template: '<div><slot /></div>' };

/** I menu sono finti: si leggono le props che ricevono e si emette ciò che manderebbero. */
const MenuFiltroSelect = {
    name: 'MenuFiltroSelect',
    props: ['modelValue', 'options', 'id', 'errore'],
    emits: ['update:modelValue'],
    template: '<div :data-menu="id" :data-valore="modelValue" />',
};
const MenuFiltroMultiSelect = {
    name: 'MenuFiltroMultiSelect',
    props: ['modelValue', 'options', 'id', 'disabled', 'errore'],
    emits: ['update:modelValue'],
    template: '<div :data-menu="id" :data-bloccato="disabled ? \'si\' : \'no\'" />',
};

function monta(gestibile: boolean, utente: Record<string, unknown> = contabile, permessi: unknown[] = permessiDiChiApre) {
    return mount(ModificaUtente, {
        props: {
            user: utente as never,
            permissions: permessi as never,
            anagrafiche: [{ id: 31, nome: 'Studio Rossi', indirizzo: 'Via Roma 1' }] as never,
            roles: opzioniDellAmministratore as never,
            gestibile,
        },
        global: {
            mocks: { route: (n: string) => `/${n}` },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                StoriaDellaScheda: { props: ['tipo', 'id'], template: '<button data-storia :data-tipo="tipo" />' },
                UtentiGuide: true,
                Alert: true,
                AvvisoNonSalvato: true,
                MenuFiltroSelect,
                MenuFiltroMultiSelect,
            },
        },
    });
}

type Pagina = ReturnType<typeof monta>;

const menu = (pagina: Pagina, id: string) =>
    pagina.findAllComponents({ name: id === 'permessi' ? 'MenuFiltroMultiSelect' : 'MenuFiltroSelect' }).find((m) => m.props('id') === id)!;
const etichetteDeiPermessi = (pagina: Pagina) => (menu(pagina, 'permessi').props('options') as { label: string }[]).map((o) => o.label);
const ultimoInvio = () => vi.mocked(router.put).mock.calls.at(-1)!;

async function salva(pagina: Pagina) {
    await pagina.get('form').trigger('submit');
}

beforeEach(() => {
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.put).mockClear();
    chiApre.roles = ['amministratore'];
});

describe('ModificaUtente — con i dati che il server manda (Coda 258, decisione 136.1)', () => {
    test('aperta e mandata senza toccare niente, manda i dati ricevuti', async () => {
        await salva(monta(true));

        expect(ultimoInvio()[0]).toBe('/utenti.update');
        expect(ultimoInvio()[1]).toEqual({
            name: "D'Àngelo «Contabile»",
            email: 'contabile@example.com',
            roles: 5,
            permissions: [9],
            anagrafica: 31,
        });
    });

    test('la tendina mostra il ruolo dell\'utente con la maiuscola, e a destra i permessi che il ruolo porta', () => {
        const pagina = monta(true);

        expect(menu(pagina, 'ruolo').props('modelValue')).toBe('5');
        expect((menu(pagina, 'ruolo').props('options') as { label: string }[]).map((o) => o.label)).toContain('Contabile');
        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Permessi dal ruolo Contabile');
        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Gestisci impostazioni generali');
    });

    test('cambiare ruolo cambia la colonna di destra', async () => {
        const pagina = monta(true, contabile);
        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '2');
        await pagina.vm.$nextTick();

        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Permessi dal ruolo Utente');
        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Il ruolo non dà nessun permesso.');
    });

    test('un errore del server sui permessi aggiuntivi si vede sotto la loro tendina', async () => {
        const pagina = monta(true);
        (pagina.vm as unknown as { $: { setupState: { form: { setError: (c: string, m: string) => void } } } }).$.setupState.form.setError(
            'permissions',
            'Solo un amministratore può cambiare i permessi aggiuntivi.',
        );
        await pagina.vm.$nextTick();

        expect(pagina.html()).toContain('Solo un amministratore può cambiare i permessi aggiuntivi.');
        expect(menu(pagina, 'permessi').props('errore')).toBe(true);
    });

    test('nella portata la pagina non mostra la nota e lascia cambiare tutto', () => {
        const pagina = monta(true);

        expect(pagina.find('[data-test="fuori-portata"]').exists()).toBe(false);
        expect((pagina.get('#email').element as HTMLInputElement).disabled).toBe(false);
        expect(pagina.find('[data-ruolo-bloccato]').exists()).toBe(false);
        expect(menu(pagina, 'permessi').props('disabled')).toBe(false);
    });

    test('in alto «Storia» dell\'utente e «Guida»; in basso «Salva» e «Annulla»', () => {
        const pagina = monta(true);

        expect(pagina.get('[data-storia]').attributes('data-tipo')).toBe('utente');
        expect(pagina.find('[data-azione="guida"]').exists()).toBe(true);
        expect(pagina.get('[data-azione="salva-basso"]').text()).toBe('Salva');
        expect(pagina.get('[data-azione="annulla-basso"]').attributes('href')).toBe('/utenti.index');
    });

    test('il testo sotto l\'email dice dell\'avviso al vecchio indirizzo', () => {
        expect(monta(true).text()).toContain('Se la cambi, il vecchio indirizzo riceve un avviso.');
    });
});

describe('ModificaUtente — la difesa per un account fuori portata (Coda 258, decisione 134.1)', () => {
    test('la pagina dice perché, e non lascia cambiare email, ruolo e permessi aggiuntivi', () => {
        const pagina = monta(false);

        expect(pagina.get('[data-test="fuori-portata"]').text()).toContain('users.label.fuori_portata');
        expect((pagina.get('#email').element as HTMLInputElement).disabled).toBe(true);
        expect((pagina.get('#name').element as HTMLInputElement).disabled).toBe(false);
        expect(pagina.get('[data-ruolo-bloccato]').text()).toBe('Contabile');
        expect(menu(pagina, 'permessi').props('disabled')).toBe(true);
        expect(menu(pagina, 'anagrafica')).toBeTruthy();
    });
});

describe('ModificaUtente — i permessi aggiuntivi come sono nel database', () => {
    const giaNelRuolo = { id: 2, name: 'Gestisci impostazioni generali', description: 'x' };
    const sulleProprieSegnalazioni = { id: 40, name: 'Modifica le proprie segnalazioni', description: 'y' };

    test('un permesso aggiuntivo che il ruolo dà già resta nella scheda, segnato, e si rimanda', async () => {
        const pagina = monta(true, { ...contabile, permissions: [giaNelRuolo, contabile.permissions[0]] },
            [...permessiDiChiApre, { id: 2, name: 'Gestisci impostazioni generali' }]);

        expect(etichetteDeiPermessi(pagina)).toContain('Gestisci impostazioni generali · anche dal ruolo');
        expect(pagina.get('[data-permessi-del-ruolo]').find('[data-anche-aggiuntivo]').exists()).toBe(true);

        await salva(pagina);
        expect(ultimoInvio()[1]).toMatchObject({ permissions: [2, 9] });
    });

    test('cambiare ruolo non toglie i permessi aggiuntivi che il ruolo nuovo dà già', async () => {
        const ruoloConIlPermesso = { id: 6, name: 'Segreteria', permissions: [{ id: 9, name: 'Visualizza utenti' }] };
        const pagina = monta(true, contabile, permessiDiChiApre);
        await pagina.setProps({ roles: [...opzioniDellAmministratore, ruoloConIlPermesso] as never });

        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '6');
        await pagina.vm.$nextTick();

        await salva(pagina);
        expect(ultimoInvio()[1]).toMatchObject({ roles: 6, permissions: [9] });
    });

    test('un permesso aggiuntivo che chi apre la scheda non ha si vede in sola lettura, fuori dalla tendina', async () => {
        const pagina = monta(true, { ...contabile, permissions: [contabile.permissions[0], sulleProprieSegnalazioni] });

        expect(pagina.get('[data-test="solo-in-lettura"]').text()).toContain('Modifica le proprie segnalazioni');
        expect(pagina.get('[data-test="solo-in-lettura"]').text()).toContain('Lo può togliere solo chi ha questo permesso.');
        expect(etichetteDeiPermessi(pagina)).not.toContain('Modifica le proprie segnalazioni');

        // Non si manda: il server lo conserva.
        await salva(pagina);
        expect(ultimoInvio()[1]).toMatchObject({ permissions: [9] });
    });

    test('togliere un permesso dalla tendina lo toglie dall\'invio', async () => {
        const pagina = monta(true);
        menu(pagina, 'permessi').vm.$emit('update:modelValue', []);
        await pagina.vm.$nextTick();

        await salva(pagina);
        expect(ultimoInvio()[1]).toMatchObject({ permissions: [] });
    });
});

describe('ModificaUtente — il pannello come permesso aggiuntivo', () => {
    const pannello = { id: 1, name: 'Accesso pannello amministratore' };

    test('la tendina non lo propone a chi non è amministratore', () => {
        chiApre.roles = ['collaboratore'];
        const pagina = monta(true, contabile, [...permessiDiChiApre, pannello]);

        expect(etichetteDeiPermessi(pagina)).not.toContain('Accesso pannello amministratore');
        expect(etichetteDeiPermessi(pagina)).toContain('Visualizza comunicazioni');
    });

    test('la tendina lo propone all\'amministratore', () => {
        expect(etichetteDeiPermessi(monta(true, contabile, [...permessiDiChiApre, pannello]))).toContain('Accesso pannello amministratore');
    });

    test('chi lo ha già lo conserva, anche se chi apre non è amministratore', async () => {
        chiApre.roles = ['collaboratore'];
        const pagina = monta(true, { ...contabile, permissions: [pannello] }, [...permessiDiChiApre, pannello]);

        await salva(pagina);
        expect(ultimoInvio()[1]).toMatchObject({ permissions: [1] });
    });
});
