// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** La domanda di un evento che si ripete: per spostarlo dal calendario (Coda 1055) dice la data nuova e offre le stesse due scelte del modificare. */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import FinestraSerieEvento from './FinestraSerieEvento.vue';

const passa = { template: '<div><slot /></div>' };
const evento = { id: 2, title: 'Pulizia delle scale', giorno: '2027-01-11', ricorrenza: { frequency: 'weekly', interval: 2, by_day: ['MO'], until: null } };

const monta = (azione: string, altro: Record<string, unknown> = {}) =>
    mount(FinestraSerieEvento as never, {
        props: { open: true, evento, azione, ...altro } as never,
        global: { stubs: { AlertDialog: passa, AlertDialogContent: passa, AlertDialogHeader: passa, AlertDialogTitle: passa, AlertDialogDescription: passa, AlertDialogFooter: passa } },
    });

const scelte = (finestra: ReturnType<typeof monta>) => finestra.findAll('[data-scelta-serie]').map((s) => s.attributes('data-scelta-serie'));

describe('La domanda della serie', () => {
    test('spostare: la data nuova, «solo quello» o «tutta la serie», e «Sposta»', async () => {
        const finestra = monta('sposta', { quando: 'Martedì 12 gennaio, 15:30 – 17:30' });
        expect(finestra.text()).toContain('Spostare «Pulizia delle scale»?');
        expect(finestra.text()).toContain('Nuova data: martedì 12 gennaio, 15:30 – 17:30.');
        expect(scelte(finestra)).toEqual(['only_this', 'all']);
        expect(finestra.find('[data-conferma-serie]').text()).toBe('Sposta');
        await finestra.find('input[value="all"]').setValue(true);
        await finestra.find('[data-conferma-serie]').trigger('click');
        expect(finestra.emitted('conferma')).toEqual([['all']]);
    });

    test('modificare ed eliminare restano come prima', () => {
        expect(scelte(monta('modifica'))).toEqual(['only_this', 'all']);
        expect(monta('modifica').find('[data-conferma-serie]').text()).toBe('Continua');
        expect(scelte(monta('elimina'))).toEqual(['only_this', 'this_and_future', 'all']);
        expect(monta('elimina').text()).not.toContain('Nuova data');
    });
});
