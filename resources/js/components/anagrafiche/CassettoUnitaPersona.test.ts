// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il cassetto «Unità della persona» dell'elenco delle anagrafiche (decisione 1544): il nome e «3 unità in 2 condomini» in testa; le unità divise
 * per condominio, ciascuno con il suo numero e «Apri il condominio»; ogni unità con tipo, quota e periodo come nella scheda; in fondo «Apri la
 * scheda» e «Chiudi», l'azione prima (decisione 916).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import type { UnitaDellaPersona } from '@/types/anagrafiche';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generateRoute: (nome: string) => `admin.${nome}` }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}/${parametri?.condominio ?? parametri?.anagrafica ?? ''}`;
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Cassetto = (await import('./CassettoUnitaPersona.vue')).default;
const { PULSANTE_CHIARO, PULSANTE_SCURO } = await import('@/lib/finestre/pulsanti');

const riga = (id: number, etichetta: string, condominio: [number, string], altro: Partial<UnitaDellaPersona> = {}): UnitaDellaPersona => ({
    id, etichetta, condominio_id: condominio[0], condominio: condominio[1], tipologia: 'proprietario', quota: '100.00', attivo: true, in_corso: true,
    data_inizio: '2026-01-01', data_fine: null, ...altro,
});
const UNITA = [
    riga(1, 'Int. 1C (Immobile 1C)', [16, 'Via roma']),
    riga(2, 'Int. 1B (Interno 1B)', [3, 'Condominio test'], { attivo: false, in_corso: false, data_inizio: '2024-01-01', data_fine: '2025-12-31' }),
    riga(3, 'Int. 1B (Immobile 1B)', [16, 'Via roma'], { tipologia: 'inquilino', quota: '33.3300' }),
];
const ADA = { id: '42', nome: 'Ada Conti', codice_fiscale: 'PROVA48001644', condomini: [] };

let w: VueWrapper | null = null;
const cassetto = () => document.body.querySelector('[data-cassetto-unita-persona]') as HTMLElement | null;
const apri = async (altre: Record<string, unknown> = {}) => {
    w = mount(Cassetto, { attachTo: document.body, props: { open: true, anagrafica: ADA, unita: UNITA, ...altre } as never });
    await flushPromises();
};

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('CassettoUnitaPersona', () => {
    test('in testa il nome e il riassunto', async () => {
        await apri();

        expect(cassetto()!.querySelector('[data-campo="nome"]')!.textContent!.trim()).toBe('Ada Conti');
        expect(cassetto()!.querySelector('[data-campo="riassunto"]')!.textContent!.trim()).toBe('3 unità in 2 condomini');
    });

    test('le unità per condominio, in ordine di nome, ciascuno con il suo numero e «Apri il condominio»', async () => {
        await apri();
        const gruppi = [...cassetto()!.querySelectorAll('[data-gruppo]')];

        expect(gruppi.map((g) => g.querySelector('[data-campo="condominio"]')!.textContent!.trim())).toEqual(['Condominio test', 'Via roma']);
        expect(gruppi.map((g) => g.querySelector('[data-campo="quante"]')!.textContent)).toEqual(['1 unità', '2 unità']);
        expect(gruppi.map((g) => g.querySelector('[data-azione="apri-condominio"]')!.getAttribute('href'))).toEqual([
            '/admin.gestionale.index/3',
            '/admin.gestionale.index/16',
        ]);
        expect([...gruppi[1].querySelectorAll('[data-campo="etichetta"]')].map((e) => e.textContent)).toEqual(['Int. 1B (Immobile 1B)', 'Int. 1C (Immobile 1C)']);
    });

    test('ogni unità con tipo, quota e periodo come nella scheda; «non attivo» solo dove serve', async () => {
        await apri();
        const unita = (id: string) => [...cassetto()!.querySelectorAll('[data-unita]')].find((u) => u.querySelector('[data-campo="etichetta"]')!.textContent === id)!;

        const inquilino = unita('Int. 1B (Immobile 1B)');
        expect(inquilino.querySelector('[data-campo="tipo"]')!.textContent).toBe('Inquilino');
        expect(inquilino.querySelector('[data-campo="quota"]')!.textContent).toBe('33,33 %');
        expect(inquilino.textContent).toContain('Dal');
        expect(inquilino.querySelector('[data-campo="periodo"]')!.textContent).toBe('01/01/2026');
        expect(inquilino.querySelector('[data-campo="non-attivo"]')).toBeNull();

        const finita = unita('Int. 1B (Interno 1B)');
        expect(finita.getAttribute('data-in-corso')).toBe('no');
        expect(finita.querySelector('[data-campo="non-attivo"]')!.textContent!.trim()).toBe('non attivo');
        expect(finita.querySelector('[data-campo="periodo"]')!.textContent).toBe('01/01/2024 – 31/12/2025');
    });

    test('in fondo «Apri la scheda», nero, poi «Chiudi»: l\'azione prima', async () => {
        await apri();
        const pulsanti = [...cassetto()!.querySelectorAll('[data-azione="apri-scheda"], [data-azione="chiudi-in-fondo"]')];

        expect(pulsanti.map((p) => p.getAttribute('data-azione'))).toEqual(['apri-scheda', 'chiudi-in-fondo']);
        expect(pulsanti[0].getAttribute('href')).toBe('/admin.anagrafiche.show/42');
        expect(pulsanti[0].className).toBe(PULSANTE_SCURO);
        expect(pulsanti[1].className).toBe(PULSANTE_CHIARO);
    });

    test('«Chiudi» chiede di chiudere', async () => {
        await apri();
        (cassetto()!.querySelector('[data-azione="chiudi-in-fondo"]') as HTMLElement).click();
        await flushPromises();

        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('senza unità la frase della scheda e nessun gruppo', async () => {
        await apri({ unita: [] });

        expect(cassetto()!.querySelectorAll('[data-gruppo]')).toHaveLength(0);
        expect(cassetto()!.querySelector('[data-campo="vuoto"]')!.textContent).toBe('Non è collegata a nessuna unità.');
        expect(cassetto()!.querySelector('[data-campo="riassunto"]')!.textContent!.trim()).toBe('0 unità');
    });
});
