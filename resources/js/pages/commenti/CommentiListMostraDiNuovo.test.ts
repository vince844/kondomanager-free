// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Mostra di nuovo» nella pagina «Commenti» dello studio (decisione 456), sulla pagina a card della 1.13.0-beta.5.
 *
 * Sono le tre prove della pagina di prima, rifatte per la pagina nuova: la prova della pagina nuova (`CommentiList.test.ts`) guarda
 * che il pulsante ci sia, non dove manda. Qui:
 * - il pulsante in blocco c'è solo se fra i commenti scelti ce n'è uno nascosto che si può mostrare;
 * - manda gli id a `admin.commenti.mostra-in-blocco`, subito, senza la finestra di conferma;
 * - nel menu «…» della card la voce c'è solo con `puo_mostrare`, e usa la rotta della scheda `admin.commenti.mostra`.
 *
 * Il server ha le sue prove (`tests/Feature/CommentiPagina/MostraDiNuovoTest.php`).
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import type { CommentoRigaPagina } from '@/types/commentiPagina';

const pagina = vi.hoisted(() => ({
    url: '/admin/commenti',
    props: { auth: { user: { id: 1, name: 'Amministratore', roles: ['amministratore'], permissions: [] } }, flash: {} } as Record<string, unknown>,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
}));

const routeMock = (nome: string, parametri?: unknown) => {
    const base = `/${nome.replace(/\./g, '/')}`;
    if (parametri && typeof parametri === 'object') return base;
    return parametri !== undefined && parametri !== null ? `${base}/${parametri}` : base;
};
(globalThis as unknown as { route: unknown }).route = routeMock;

const CommentiList = (await import('./CommentiList.vue')).default;

const DOPO_AZIONE = ['commenti', 'flash', 'conteggi_card', 'conteggi_filtri', 'commenti_per_condominio', 'commenti_in_attesa', 'inbox_count'];

function riga(id: number, sovrascrivi: Partial<CommentoRigaPagina> = {}): CommentoRigaPagina {
    return {
        id,
        testo: `Il tecnico passa giovedì mattina (${id}).`,
        tipo: 'segnalazioni',
        elemento: 'Perdita in cantina',
        url_elemento: '/admin/segnalazioni/5',
        url_commenti: '/admin/segnalazioni/5#commenti',
        condominio: 'Condominio Aurora',
        discussione_con: null,
        autore: 'Mario Rossi',
        creato_il: '2026-12-02 09:30',
        modificato: false,
        stato: 'in_attesa',
        puo_rispondere: true,
        rispondi: { url: '/admin/segnalazioni/5/commenti', dati: {} },
        puo_modificare: true,
        puo_approvare: true,
        puo_nascondere: false,
        puo_mostrare: false,
        puo_eliminare: true,
        ...sovrascrivi,
    };
}

/** Un commento nascosto che chi guarda può mostrare di nuovo. */
const nascosta = (id: number) => riga(id, { stato: 'nascosto', puo_approvare: false, puo_nascondere: false, puo_mostrare: true });

/** Con `menuAperto` il menu «…» delle card è già aperto: le sue voci sono nella pagina. */
function montaPagina(righe: CommentoRigaPagina[], menuAperto = false) {
    const passa = { template: '<div><slot /></div>' };
    const menu = menuAperto
        ? {
              DropdownMenu: passa,
              DropdownMenuTrigger: passa,
              DropdownMenuContent: passa,
              DropdownMenuSeparator: { template: '<hr />' },
              DropdownMenuItem: { template: '<div v-bind="$attrs"><slot /></div>' },
          }
        : {};
    return mount(CommentiList, {
        props: {
            commenti: { data: righe, current_page: 1, last_page: 1, per_page: 15, total: righe.length },
            filtri: { cerca: '', card: '', filtri: [], tipo: '', condominio_id: null, elemento: null, elemento_nome: null, dal: '', al: '' },
            condomini: [{ id: 1, nome: 'Condominio Aurora' }],
            conteggi_card: { tutti: 10, pubblicati: 5, in_attesa: 4, nascosti: 1, questo_mese: 9 },
            conteggi_filtri: { segnalazioni: 6, comunicazioni: 4 },
            puo_moderare: true,
            commenti_per_condominio: { 1: 10 },
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' }, ...menu } },
        attachTo: document.body,
    });
}

beforeEach(() => {
    vi.restoreAllMocks();
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
    document.body.innerHTML = '';
});

describe('CommentiList — «Mostra di nuovo» (decisione 456)', () => {
    test('«Mostra di nuovo» in blocco c\'è solo se un commento scelto si può mostrare di nuovo', async () => {
        const w = montaPagina([riga(10), nascosta(12)]);
        const vm = w.vm as unknown as { scelti: number[] };

        vm.scelti = [10];
        await w.vm.$nextTick();
        expect(w.find('[data-azione-blocco="mostra"]').exists()).toBe(false);

        vm.scelti = [10, 12];
        await w.vm.$nextTick();
        expect(w.get('[data-azione-blocco="mostra"]').text()).toContain('Mostra di nuovo');
    });

    test('il pulsante in blocco manda gli id a «mostra-in-blocco», subito e senza conferma', async () => {
        const w = montaPagina([nascosta(12), nascosta(13)]);
        (w.vm as unknown as { scelti: number[] }).scelti = [12, 13];
        await w.vm.$nextTick();

        await w.get('[data-azione-blocco="mostra"]').trigger('click');

        expect(vi.mocked(router.post)).toHaveBeenCalledTimes(1);
        expect(vi.mocked(router.post)).toHaveBeenLastCalledWith(
            '/admin/commenti/mostra-in-blocco',
            { ids: [12, 13] },
            expect.objectContaining({ preserveScroll: true, only: DOPO_AZIONE }),
        );
        expect(document.body.querySelector('[data-azione="conferma"]')).toBeNull();
    });

    test('nel menu della card «Mostra di nuovo» c\'è solo con puo_mostrare, e usa la rotta della scheda', async () => {
        const w = montaPagina([riga(10), nascosta(12)], true);

        const voci = w.findAll('[data-azione-menu="mostra"]');
        expect(voci).toHaveLength(1);
        expect(voci[0].text()).toContain('Mostra di nuovo');
        // La voce è nella card del commento nascosto, non in quella dell'altro.
        expect(w.findAll('[data-commento-card]')[1].find('[data-azione-menu="mostra"]').exists()).toBe(true);

        await voci[0].trigger('click');
        expect(vi.mocked(router.post)).toHaveBeenCalledWith('/admin/commenti/mostra/12', {}, expect.objectContaining({ preserveScroll: true, only: DOPO_AZIONE }));
    });
});
