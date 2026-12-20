// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestrella del calendario dell'agenda (Coda 1055): quando, chi lo vede e ciò che si può fare, con le regole del menu della card.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
vi.mock('reka-ui', async (importOriginal) => ({ ...(await importOriginal<typeof import('reka-ui')>()), PopoverAnchor: { render: () => null } }));
vi.mock('@/components/ui/popover', () => ({ Popover: { template: '<div><slot /></div>' }, PopoverContent: { template: '<div><slot /></div>' } }));

const SchedaCalendarioAgenda = (await import('./SchedaCalendarioAgenda.vue')).default;

const riga = (extra: Record<string, unknown> = {}) => ({
    id: 1, title: 'Sopralluogo ascensore', description: null, giorno: '2027-01-14', giorno_fine: '2027-01-14', ora: '15:00', ora_fine: '16:30', occurs: null,
    recurrence_id: null, visibility: 'public', is_approved: true, categoria: { id: 1, name: 'Manutenzione' }, condomini: [{ nome: 'Via Roma' }], anagrafiche: [],
    meta: null, gruppo: null, puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra,
});

const monta = (contenuto: Record<string, unknown>) =>
    mount(SchedaCalendarioAgenda as never, { props: { open: true, contenuto, ancora: null, oggi: '2027-01-12' } as never, global: { stubs: { CassettoCondomini: true } } });

const azioni = (scheda: ReturnType<typeof monta>) => scheda.findAll('[data-azione]').map((a) => a.attributes('data-azione')).filter((a) => a !== 'chiudi-scheda');

describe('Un evento', () => {
    test('titolo, quando, categoria, chi lo vede, condominio e le azioni', async () => {
        const scheda = monta({ riga: riga() });
        expect(scheda.find('[data-titolo-scheda]').text()).toBe('Sopralluogo ascensore');
        expect(scheda.find('[data-quando]').text()).toBe('Giovedì 14 gennaio, 15:00 – 16:30');
        expect(scheda.find('[data-chi-lo-vede]').text()).toBe('Nel portale');
        expect(scheda.text()).toContain('Via Roma');
        expect(azioni(scheda)).toEqual(['modifica', 'approvazione', 'elimina']);
        await scheda.find('[data-azione="modifica"]').trigger('click');
        expect(scheda.emitted('update:open')).toEqual([[false]]);
        expect(scheda.emitted('modifica')?.[0]?.[0]).toMatchObject({ id: 1 });
    });

    test('da approvare lo dice e propone «Approva»; senza permessi non propone niente', () => {
        const daApprovare = monta({ riga: riga({ is_approved: false }) });
        expect(daApprovare.find('[data-da-approvare]').exists()).toBe(true);
        expect(daApprovare.find('[data-azione="approvazione"]').text()).toBe('Approva');
        const fermo = { modificare: false, eliminare: false, approvare: false, spostare: false };
        expect(azioni(monta({ riga: riga({ puo: fermo }) }))).toEqual([]);
    });

    test('una rata raggruppata: il totale, le persone e il piano rate, mai modifica o elimina', () => {
        const gruppo = { totale: 40864, piano_url: '/piano/3', persone: [{ nome: 'A' }, { nome: 'B' }] };
        const scheda = monta({ riga: riga({ ora: '00:00', ora_fine: null, gruppo, meta: { type: 'scadenza_rata_condomino' } }) });
        expect(scheda.text()).toContain('408,64');
        expect(scheda.find('[data-quando]').text()).toBe('Giovedì 14 gennaio, tutto il giorno');
        expect(azioni(scheda)).toEqual(['persone', 'piano-rate']);
    });

    test('la seduta di un’assemblea porta all’assemblea', () => {
        const fermo = { modificare: false, eliminare: false, approvare: false, spostare: false };
        const scheda = monta({ riga: riga({ puo: fermo, apri: { url: '/assemblea/4', etichetta: 'Apri l’assemblea' } }) });
        expect(scheda.find('[data-azione="apri"]').attributes('href')).toBe('/assemblea/4');
    });
});

test('Un posto vuoto: il giorno e le ore, e «Nuovo evento»', async () => {
    const momento = { inizio: '2027-01-21T11:00', fine: '2027-01-21T12:00' };
    const scheda = monta({ nuovo: momento });
    expect(scheda.find('[data-quando]').text()).toBe('Giovedì 21 gennaio, 11:00 – 12:00');
    expect(azioni(scheda)).toEqual(['nuovo-qui']);
    await scheda.find('[data-azione="nuovo-qui"]').trigger('click');
    expect(scheda.emitted('nuovo')?.[0]?.[0]).toEqual(momento);
});
