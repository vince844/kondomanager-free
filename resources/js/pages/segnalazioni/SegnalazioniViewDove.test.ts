// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda dello studio dice «Dove» (1.13.0-beta.6, Coda 1179, decisioni 1600 e 1601): nella riga sotto il titolo, «Inviata da Lucia Bianchi · 17/12/2026 · Ingresso ·
 * Condominio Aurora», dopo la data e prima del condominio, con l'icona del segnaposto; su telefono la stessa parola in testo, prima del condominio. Con «Altro» e il
 * testo di Paolo si legge «Altro: locale caldaia». Senza «Dove» nessuna parola e nessun puntino in più.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniView = (await import('./SegnalazioniView.vue')).default;

function monta(campi: Record<string, unknown>) {
    return shallowMount(SegnalazioniView, {
        props: {
            segnalazione: {
                id: 9, subject: 'Il portone non chiude', description: 'Resta accostato.', priority: 'media', stato: 'aperta', is_private: false, is_locked: false,
                created_at: 'ieri', creata_il: '17/12/2026 10:00',
                created_by: { user: { name: 'lbianchi' }, anagrafica: { nome: 'Lucia Bianchi' } },
                condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { nome: 'Condominio Aurora' } },
                anagrafiche: [], commenti: [], commentiInAttesa: [],
                ...campi,
            },
            commenti_config: { can_comment: true, can_create: true, can_moderate: true, can_publish: true },
        } as never,
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

const riga = (w: ReturnType<typeof monta>) => w.get('[data-dove]').element.parentElement!.textContent!.replace(/\s+/g, ' ');

describe('SegnalazioniView — «Dove» sotto il titolo', () => {
    test('su desktop: dopo la data e prima del condominio, con l\'icona', () => {
        const w = monta({ dove: 'ingresso', dove_parola: 'Ingresso' });
        expect(w.get('[data-dove]').text()).toBe('Ingresso');
        expect(w.get('[data-dove]').html()).toContain('aria-hidden="true"');
        expect(riga(w).indexOf('17/12/2026')).toBeLessThan(riga(w).indexOf('Ingresso'));
        expect(riga(w).indexOf('Ingresso')).toBeLessThan(riga(w).indexOf('Condominio Aurora'));
    });

    test('su telefono: la stessa parola in testo, prima del condominio', () => {
        const mobile = monta({ dove: 'ingresso', dove_parola: 'Ingresso' }).get('[data-dove-mobile]').element.parentElement!.textContent!.replace(/\s+/g, ' ');
        expect(mobile.indexOf('17/12/2026')).toBeLessThan(mobile.indexOf('Ingresso'));
        expect(mobile.indexOf('Ingresso')).toBeLessThan(mobile.indexOf('Condominio Aurora'));
    });

    test('con «Altro» e il testo si legge «Altro: locale caldaia»', () => {
        const w = monta({ dove: 'altro', dove_altro: 'locale caldaia', dove_parola: 'Altro: locale caldaia' });
        expect(w.get('[data-dove]').text()).toBe('Altro: locale caldaia');
        expect(w.get('[data-dove-mobile]').text()).toBe('Altro: locale caldaia');
    });

    test('senza «Dove» non c\'è niente', () => {
        const w = monta({ dove: null, dove_parola: null });
        expect(w.find('[data-dove]').exists()).toBe(false);
        expect(w.find('[data-dove-mobile]').exists()).toBe(false);
        expect(w.find('[data-parametro="dove"]').exists()).toBe(false);
    });

    // Decisione 1608: con 60 caratteri la riga andava a capo, il condominio scendeva e un «·» restava da solo (prova a video della tappa 4b)
    const LUNGO = 'Altro: locale tecnico del seminterrato, dietro ai box delle auto B2';

    test('nella riga sotto il titolo «Dove» si taglia con i puntini a 15rem, e il testo intero si legge passandoci sopra', () => {
        const testo = monta({ dove: 'altro', dove_altro: 'locale tecnico del seminterrato, dietro ai box delle auto B2', dove_parola: LUNGO })
            .get('[data-dove] [data-dove-testo]');
        expect(testo.text()).toBe(LUNGO);
        expect(testo.classes()).toEqual(expect.arrayContaining(['truncate', 'max-w-[15rem]']));
        expect(testo.attributes('title')).toBe(LUNGO);
    });

    test('in «Dettagli e visibilità», sotto «Condominio», la riga «Dove» con il testo intero, che va a capo e non si taglia', () => {
        const w = monta({ dove: 'altro', dove_altro: 'locale tecnico del seminterrato, dietro ai box delle auto B2', dove_parola: LUNGO });
        const dettagli = w.get('[data-card-dettagli]');
        const riga = dettagli.get('[data-parametro="dove"]');
        expect(riga.text()).toBe(LUNGO);
        expect(riga.html()).not.toContain('truncate');
        expect(riga.classes()).toContain('break-words');
        const etichette = dettagli.findAll('.text-muted-foreground').map((e) => e.text());
        expect(etichette.indexOf('Dove')).toBe(etichette.indexOf('segnalazioni.label.building') + 1);
    });
});
