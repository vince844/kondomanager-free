// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const routerMock = vi.hoisted(() => ({ visit: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a :href="href"><slot /></a>', props: ['href'] },
    router: routerMock,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => `admin.${nome}`,
        hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (k: string) => k }));
(globalThis as Record<string, unknown>).route = (nome: string, params?: Record<string, unknown>) =>
    params?.id ? `/${nome}/${params.id}` : `/${nome}`;

import AttivitaRecentiStudio from './AttivitaRecentiStudio.vue';

beforeEach(() => {
    routerMock.visit.mockClear();
});

describe('AttivitaRecentiStudio', () => {
    const propsDiProva = {
        segnalazioni: [
            {
                id: 11,
                subject: 'Perdita nel locale contatori',
                description: 'Acqua a terra',
                created_at: '2 ore fa',
                created_by: { user: { id: 1, name: 'Mario Rossi' }, anagrafica: null },
                condominio: { full: { id: 1, nome: 'Condominio Acacie' }, option: null },
                stato: 'aperta',
                priority: 'alta',
            },
        ],
        comunicazioni: [
            {
                id: 22,
                subject: 'Interruzione acqua potabile',
                description: 'Martedì mattina',
                created_at: 'ieri',
                pubblicata_il: 'ieri',
                is_published: true,
                is_approved: true,
                created_by: { user: { id: 2, name: 'Studio Rossi' }, anagrafica: null },
                condomini: { full: [{ id: 2, nome: 'Condominio Magnolie' }], options: [] },
                priority: 'media',
            },
        ],
        documenti: [
            {
                id: 33,
                name: 'Verbale assemblea 2026.pdf',
                description: '',
                created_at: '2 giorni fa',
                mime_type: 'PDF',
                file_size: 1468006,
                condomini: { full: [{ id: 3, nome: 'Condominio Tigli' }], options: [] },
            },
        ],
        eventi: {
            total: 1,
            data: [
                {
                    id: 44,
                    title: 'Sopralluogo impresa tetto',
                    description: 'Ore 10:30',
                    occurs_at: '02/12/2026 alle 10:30',
                    condomini: [{ id: 4, nome: 'Condominio Collaudo 46' }],
                    categoria: { name: 'Manutenzione' },
                },
            ],
        },
    } as never;

    test('mostra lista unificata in Tutte con badge tipo, filtra per scheda con badge stato e naviga al clic', async () => {
        const w = mount(AttivitaRecentiStudio, {
            props: propsDiProva,
            global: {
                stubs: { EventDetailsDialog: true },
                mocks: { route: (globalThis as Record<string, unknown>).route },
            },
        });

        expect(w.findAll('[data-riga-attivita]')).toHaveLength(4);
        expect(w.get('[data-riga-attivita="seg-11"]').text()).toContain('Segnalazione');
        expect(w.get('[data-riga-attivita="seg-11"]').text()).toContain('Condominio Acacie');

        await w.get('[data-riga-attivita="seg-11"]').trigger('click');
        expect(routerMock.visit).toHaveBeenCalledWith('/admin.segnalazioni.show/11');

        await w.get('[data-tab-attivita="segnalazioni"]').trigger('click');
        expect(w.findAll('[data-riga-attivita]')).toHaveLength(1);
        expect(w.get('[data-riga-attivita="seg-11"]').text()).toContain('Aperta');
        expect(w.get('[data-cta-attivita]').text()).toContain('Tutte le segnalazioni');

        await w.get('[data-tab-attivita="documenti"]').trigger('click');
        const rigaDoc = w.get('[data-riga-attivita="doc-33"]');
        expect(rigaDoc.element.tagName).toBe('A');
        expect(rigaDoc.attributes('href')).toBe('/admin.documenti.download/33');
        expect(rigaDoc.text()).toContain('PDF · 1,4 MB');
    });

    test('Coda 1156 — la comunicazione da approvare non è «Pubblicata in bacheca»: lo stato è quello dell\'elenco della bacheca', async () => {
        const comunicazione = (id: number, is_published: boolean, is_approved: boolean) => ({
            id, subject: `Avviso ${id}`, description: '', created_at: 'oggi', pubblicata_il: null, is_published, is_approved,
            created_by: { user: { id: 5, name: 'Sara Bellini' }, anagrafica: null }, condomini: { full: [], options: [] }, priority: 'media',
        });
        const w = mount(AttivitaRecentiStudio, {
            props: { ...(propsDiProva as Record<string, unknown>), comunicazioni: [comunicazione(1, true, false), comunicazione(2, false, true), comunicazione(3, true, true)] } as never,
            global: { stubs: { EventDetailsDialog: true }, mocks: { route: (globalThis as Record<string, unknown>).route } },
        });

        await w.get('[data-tab-attivita="comunicazioni"]').trigger('click');
        expect(w.get('[data-riga-attivita="com-1"]').text()).toContain('Scritta da Sara Bellini, da approvare');
        expect(w.get('[data-riga-attivita="com-1"]').text()).not.toContain('Pubblicata in bacheca');
        expect(w.get('[data-riga-attivita="com-2"]').text()).toContain('Bozza di Sara Bellini');
        expect(w.get('[data-riga-attivita="com-3"]').text()).toContain('Pubblicata in bacheca da Sara Bellini');
        expect(w.get('[data-riga-attivita="com-1"]').text()).toContain('Da approvare');
        expect(w.get('[data-riga-attivita="com-2"]').text()).toContain('Bozza');
        expect(w.get('[data-riga-attivita="com-3"]').text()).toContain('Pubblicata');
    });

    test('la scheda in cui si è ha il fondo grigio sulla barra bianca, come la voce attiva del menu in alto', async () => {
        const w = mount(AttivitaRecentiStudio, {
            props: propsDiProva,
            global: { stubs: { EventDetailsDialog: true }, mocks: { route: (globalThis as Record<string, unknown>).route } },
        });
        const grigie = () => w.findAll('[data-tab-attivita]').filter((t) => t.classes('bg-secondary')).map((t) => t.attributes('data-tab-attivita'));

        expect(w.get('[data-tab-attivita]').element.parentElement!.className).toContain('bg-card');
        expect(grigie()).toEqual(['tutte']);

        await w.get('[data-tab-attivita="agenda"]').trigger('click');
        expect(grigie()).toEqual(['agenda']);
    });

    test('quando una categoria è vuota mostra stato vuoto tratteggiato con titolo e descrizione senza pulsanti', async () => {
        const w = mount(AttivitaRecentiStudio, {
            props: {
                segnalazioni: [],
                comunicazioni: [],
                documenti: [],
                eventi: { total: 0, data: [] },
            } as never,
            global: {
                stubs: { EventDetailsDialog: true },
                mocks: { route: (globalThis as Record<string, unknown>).route },
            },
        });

        await w.get('[data-tab-attivita="agenda"]').trigger('click');
        const vuoto = w.get('[data-stato-vuoto-attivita]');
        expect(vuoto.text()).toContain('Nessun appuntamento in agenda');
        expect(vuoto.text()).toContain('Non ci sono eventi o scadenze in programma nei prossimi 90 giorni.');
        expect(vuoto.html()).toContain('border-dashed');
        expect(vuoto.find('a').exists()).toBe(false);
        expect(vuoto.find('button').exists()).toBe(false);
        expect(w.get('[data-cta-attivita]').text()).toContain('Apri Da fare');
        expect(w.get('[data-cta-attivita]').attributes('href')).toBe('/admin.inbox');
    });
});
