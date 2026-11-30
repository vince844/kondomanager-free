// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le discussioni di prima del cambio dei destinatari, nel pannello: il titolo si legge anche se è l'unica discussione, e non c'è il
 * modulo per scrivere né la frase «La leggono solo questa persona e lo studio».
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const DiscussioniComunicazione = (await import('./DiscussioniComunicazione.vue')).default;

const diPrima = {
    chiave: 'prima:tutti', tipo: 'prima', titolo: 'Prima del cambio dei destinatari', puo_scrivere: false,
    commenti: [{ id: 2, corpo: 'Chi paga il ponteggio?', stato: 'pubblicato', autore: { id: 3, name: 'Mario Rossi', nome: 'Mario Rossi' },
        azioni: { modifica: false, elimina: false, approva: false, nascondi: false, mostra: false } }],
};

describe('Discussioni di prima del cambio dei destinatari', () => {
    test('il titolo si legge anche da sola, senza modulo e senza la frase della discussione privata', () => {
        const pagina = mount(DiscussioniComunicazione, {
            props: {
                comunicazioneId: 7, porta: 'admin', discussioni: [diPrima] as never,
                config: { can_comment: true, commenti_moderati: false, puo_impostare: true, puo_moderare: true },
            },
            global: { mocks: { route: (n: string) => `/${n}` }, stubs: { FormCommento: true } },
        });

        expect(pagina.find('h4').text()).toBe('Prima del cambio dei destinatari');
        expect(pagina.text()).toContain('Chi paga il ponteggio?');
        expect(pagina.text()).not.toContain('commenti.discussione_privata_pannello');
        expect(pagina.findComponent({ name: 'FormCommento' }).exists()).toBe(false);
        expect(pagina.findAll('button[aria-label]')).toHaveLength(0);
    });
});
