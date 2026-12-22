// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco dello studio dice «Dove» (1.13.0-beta.6, Coda 1179, decisioni 1600 e 1601): nel piede della riga, subito dopo il condominio e prima di «Inviata da»,
 * con l'icona del segnaposto; su telefono nel cassetto «Dettagli», sotto il condominio. Lucia Bianchi manda «Il portone non chiude» e sceglie «Ingresso»;
 * Paolo sceglie «Altro» e scrive «locale caldaia»: si legge «Altro: locale caldaia». Senza «Dove» non c'è niente, nemmeno il segnaposto.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generateRoute: (n: string) => n, generatePath: (p: string) => `/${p}`, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Card = (await import('./CardSegnalazioneStudio.vue')).default;

function monta(campi: Record<string, unknown>) {
    return mount(Card, {
        props: {
            segnalazione: {
                id: 1, subject: 'Il portone non chiude', description: 'Resta accostato.', priority: 'media', stato: 'aperta', created_at: 'ieri', creata_il: '17/12/2026 10:00',
                data_riferimento: '2026-12-17', is_published: true, is_approved: true, is_private: false, is_locked: false, is_featured: false,
                created_by: { user: { name: 'Lucia Bianchi' }, anagrafica: { nome: 'Lucia Bianchi' } },
                condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { nome: 'Condominio Aurora' } },
                anagrafiche: [], assegnata_a: null, contatori: { commenti: 0, allegati: 0, in_attesa: 0 },
                ...campi,
            },
        } as never,
        global: { mocks: { route: (n: string) => `/${n}` }, stubs: { Tooltip: true, DropdownMenu: true, ConfirmDialog: true } },
    });
}

describe('CardSegnalazioneStudio — «Dove»', () => {
    test('nel piede, subito dopo il condominio e prima di «Inviata da», con l\'icona', () => {
        const w = monta({ dove: 'ingresso', dove_parola: 'Ingresso' });
        const dove = w.get('[data-dove]');
        expect(dove.text()).toBe('Ingresso');
        expect(dove.find('svg').attributes('aria-hidden')).toBe('true');
        const piede = w.get('[data-dove]').element.parentElement!.textContent!.replace(/\s+/g, ' ');
        expect(piede.indexOf('Condominio Aurora')).toBeLessThan(piede.indexOf('Ingresso'));
        expect(piede.indexOf('Ingresso')).toBeLessThan(piede.indexOf('Inviata da'));
    });

    test('un testo lungo si taglia con i puntini come il badge del condominio, e intero passandoci sopra (decisione 1608)', () => {
        const lungo = 'Altro: locale tecnico del seminterrato, dietro ai box delle auto B2';
        const testo = monta({ dove: 'altro', dove_altro: 'locale tecnico del seminterrato, dietro ai box delle auto B2', dove_parola: lungo }).get('[data-dove] [data-dove-testo]');
        expect(testo.text()).toBe(lungo);
        expect(testo.classes()).toEqual(expect.arrayContaining(['truncate', 'max-w-[220px]']));
        expect(testo.attributes('title')).toBe(lungo);
    });

    test('con «Altro» e il testo si legge «Altro: locale caldaia»', () => {
        expect(monta({ dove: 'altro', dove_altro: 'locale caldaia', dove_parola: 'Altro: locale caldaia' }).get('[data-dove]').text()).toBe('Altro: locale caldaia');
    });

    test('su telefono, nel cassetto «Dettagli», sotto il condominio', async () => {
        const w = monta({ dove: 'ingresso', dove_parola: 'Ingresso' });
        await w.findAll('button').find((b) => b.text().includes('Dettagli'))!.trigger('click');
        const riga = w.get('[data-dove-mobile]');
        expect(riga.text()).toContain('Dove');
        expect(riga.text()).toContain('Ingresso');
    });

    test('con le persone coinvolte, fra «Dove» e «1 residente coinvolto» c\'è il «·» (prova a video della tappa 4b)', () => {
        const piede = (campi: Record<string, unknown>) =>
            monta(campi).get('[data-apri-persone]').element.parentElement!.textContent!.replace(/\s+/g, '');
        const conLaPersona = { anagrafiche: [{ id: 11, nome: 'Cecilia Angeli' }] };

        expect(piede({ ...conLaPersona, dove: 'casa_mia', dove_parola: 'Appartamento' })).toContain('Appartamento·1residentecoinvolto');
        expect(piede({ ...conLaPersona, dove: null, dove_parola: null })).not.toContain('·1residentecoinvolto');
    });

    test('senza «Dove» non c\'è niente: né la parola, né il segnaposto, né la riga del telefono', async () => {
        const w = monta({ dove: null, dove_parola: null });
        await w.findAll('button').find((b) => b.text().includes('Dettagli'))!.trigger('click');
        expect(w.find('[data-dove]').exists()).toBe(false);
        expect(w.find('[data-dove-mobile]').exists()).toBe(false);
    });
});
