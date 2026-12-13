// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Crediti da compensare» nella fila della tesoreria: «Compensa» apre «Nuovo incasso» puntato sulla rata, «Rimborsa» l'estratto conto; chi non ha niente da
 * compensare ha solo «Rimborsa». Niente scorrimento dentro la card, e la card non si allunga: fino a 8 persone tutte, oltre le prime 5 e «Mostra tutte», che apre una finestra con
 * l'elenco intero. Scritte da 12 px in su.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const axiosGet = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}?${Object.values(p).join('-')}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

import CreditiDaCompensareWidget from './CreditiDaCompensareWidget.vue';

const credito = (n: number, azionabile = true) => ({
    anagrafica_id: n, nome: `Persona ${n}`, totale_formatted: '€ 50,00', compensabile_cents: azionabile ? 5000 : 0, azionabile, compensabile_formatted: '€ 50,00',
    copre: azionabile ? 'Copre la rata 3 del 05/12/2026.' : 'Nessuna rata aperta da coprire.', rata_bersaglio_id: azionabile ? 30 + n : null,
    url: `/incasso?prefill_anagrafica_id=${n}`, url_estratto_conto: `/estratto/${n}`,
});
const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/pages/gestionale/dashboard/components/CreditiDaCompensareWidget.vue'), 'utf8');
const sorgenteDellaRiga = readFileSync(resolve(process.cwd(), 'resources/js/pages/gestionale/dashboard/components/RigaCreditoDaCompensare.vue'), 'utf8');

describe('«Crediti da compensare»', () => {
    test('«Compensa» e «Rimborsa» con i loro indirizzi; senza niente da compensare, solo «Rimborsa»', () => {
        const w = mount(CreditiDaCompensareWidget, { props: { crediti: [credito(1), credito(2, false)] } });
        const righe = w.findAll('[data-testid="riga-credito"]');
        expect(righe[0].get('[data-testid="compensa"]').attributes('href')).toBe('/incasso?prefill_anagrafica_id=1');
        expect(righe[0].get('[data-testid="rimborsa"]').attributes('href')).toBe('/estratto/1');
        expect(righe[1].find('[data-testid="compensa"]').exists()).toBe(false);
        expect(righe[1].text()).toContain('Nessuna rata aperta da coprire.');
    });

    test('fino a 8 tutte; oltre le prime 5 e «Mostra tutte», che apre la finestra con l\'elenco intero: la card resta di 5 righe', async () => {
        expect(mount(CreditiDaCompensareWidget, { props: { crediti: Array.from({ length: 8 }, (_, i) => credito(i + 1)) } }).findAll('[data-testid="riga-credito"]')).toHaveLength(8);
        const w = mount(CreditiDaCompensareWidget, { attachTo: document.body, props: { crediti: Array.from({ length: 12 }, (_, i) => credito(i + 1)) } });
        const nellaCard = () => document.body.querySelector('[data-testid="crediti-da-compensare"]')!.querySelectorAll('[data-testid="riga-credito"]').length;
        expect(nellaCard()).toBe(5);
        expect(w.get('[data-testid="fondo-crediti"]').text()).toContain('Qui le prime 5; mancano 7 persone');
        expect(w.get('[data-testid="mostra-tutte-crediti"]').text()).toBe('Mostra tutte');
        await w.get('[data-testid="mostra-tutte-crediti"]').trigger('click');
        await flushPromises();
        const finestra = document.body.querySelector('[data-testid="finestra-crediti"]') as HTMLElement;
        expect(finestra).not.toBeNull();
        expect(finestra.querySelectorAll('[data-testid="riga-credito"]')).toHaveLength(12);
        expect(finestra.querySelector('[data-testid="riga-credito"] [data-testid="compensa"]')!.getAttribute('href')).toBe('/incasso?prefill_anagrafica_id=1');
        expect(finestra.textContent).toContain('Chiudi');
        expect(nellaCard()).toBe(5);
        w.unmount();
        document.body.innerHTML = '';
    });

    test('nessuno scorrimento dentro la card (la finestra dell\'elenco intero scorre lei), nessuna scritta sotto i 12 px', () => {
        expect(sorgente.slice(0, sorgente.indexOf('<Dialog'))).not.toMatch(/overflow-y-auto|max-h-\[/);
        expect(sorgente + sorgenteDellaRiga).not.toMatch(/text-\[(9|10|11)px\]/);
        expect(sorgenteDellaRiga).not.toMatch(/overflow-y-auto|max-h-\[/);
    });
});

describe('l\'acconto fra i crediti da compensare', () => {
    const acconto = {
        chiave: 'acconto-9-4', acconto: true, anagrafica_id: 9, unita: 'Interno 7', nome: 'Bianchi Luca', totale_formatted: '€ 200,00', compensabile_cents: 0, azionabile: false,
        compensabile_formatted: '€ 0,00', copre: 'Acconto € 200,00, versato il 20/04/2027: da scalare dalla prima rata della Gestione ordinaria 2027', rata_bersaglio_id: null,
        url: '/incasso?prefill_anagrafica_id=9', url_estratto_conto: '/estratto/9',
    };

    const senzaQuote = {
        chiave: 'acconto-2019-1292', acconto: true, anagrafica_id: 2019, unita: 'Interno 2', nome: 'Anna Bianchi', totale_formatted: '€ 150,00', compensabile_cents: 0, azionabile: false,
        compensabile_formatted: '€ 0,00', copre: 'Acconto € 150,00, versato il 10/06/2025', rata_bersaglio_id: null,
        url: '/incasso?prefill_anagrafica_id=2019', url_estratto_conto: '/estratto/2019', gestione_id: 1292, gestione: 'Facciata 2025', saldo: 15000, utile: 15000, senza_quote: true,
    };

    test('l\'acconto di chi ha quote: nome e unità, il badge giallo «Acconto» e la cifra; un solo pulsante, l\'estratto conto, niente «Sposta» né «Rimborsa»', () => {
        const w = mount(CreditiDaCompensareWidget, { props: { crediti: [{ ...acconto, gestione_id: 4, gestione: 'Gestione ordinaria 2027', saldo: 20000, utile: 20000, senza_quote: false }] } });
        const riga = w.get('[data-testid="riga-credito"]');
        expect(riga.text()).toContain('Bianchi Luca, Interno 7');
        expect(riga.text()).toContain('€ 200,00');
        const badge = riga.get('[data-testid="badge-acconto"]');
        expect(badge.text()).toBe('Acconto');
        expect(badge.classes()).toContain('rounded-md');
        expect(riga.text()).toContain('da scalare dalla prima rata');
        expect(riga.find('[data-testid="compensa"]').exists()).toBe(false);
        expect(riga.find('[data-testid="rimborsa"]').exists()).toBe(false);
        expect(riga.find('[data-testid="sposta-acconto"]').exists()).toBe(false);
        expect(riga.find('[data-testid="senza-quote"]').exists()).toBe(false);
        expect(riga.get('[data-testid="estratto-conto-acconto"]').attributes('href')).toBe('/estratto/9');
    });

    test('un acconto senza quote: la frase sotto il nome, il nome che porta all\'estratto conto e due pulsanti «Sposta…» e «Rimborsa…» in due colonne', () => {
        const w = mount(CreditiDaCompensareWidget, { props: { condominioId: 302, crediti: [senzaQuote] } });
        const riga = w.get('[data-testid="riga-credito"]');
        expect(riga.get('[data-testid="senza-quote"]').text()).toBe('Senza quote nella gestione Facciata 2025: spostalo o rimborsalo');
        expect(riga.get('[data-testid="nome-acconto"]').attributes('href')).toBe('/estratto/2019');
        expect(riga.text()).toContain('Acconto € 150,00, versato il 10/06/2025');
        expect(riga.get('[data-testid="sposta-acconto"]').text()).toBe('Sposta…');
        expect(riga.get('[data-testid="rimborsa-acconto"]').text()).toBe('Rimborsa…');
        expect(riga.get('[data-testid="sposta-acconto"]').element.parentElement!.className).toContain('grid-cols-2');
        expect(riga.find('[data-testid="estratto-conto-acconto"]').exists()).toBe(false);
        expect(riga.find('[data-testid="compensa"]').exists()).toBe(false);
        expect(riga.find('[data-testid="rimborsa"]').exists()).toBe(false);
    });

    test('i due pulsanti aprono le finestre, montate una volta nella card, con la persona e la gestione dell\'acconto', async () => {
        axiosGet.mockResolvedValue({ data: { persona: { id: 2019, nome: 'Anna Bianchi' }, acconto: { gestione_id: 1292, gestione: 'Facciata 2025', saldo: 15000, anno_dopo: 0, utile: 15000, data: '2025-06-10', data_formattata: '10/06/2025', senza_quote: true },
            destinazioni: [], casse: [], oggi: '2026-12-12', rifiuto_sposta: null } });
        const w = mount(CreditiDaCompensareWidget, { attachTo: document.body, props: { condominioId: 302, crediti: [senzaQuote, { ...senzaQuote, chiave: 'acconto-2020-1293', anagrafica_id: 2020, gestione_id: 1293 }] } });
        expect(document.body.querySelector('[data-testid="finestra-sposta-acconto"]')).toBeNull();
        await w.findAll('[data-testid="sposta-acconto"]')[0].trigger('click');
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledWith('/gestionale.anagrafiche.acconti.finestra?302-2019-1292');
        expect(document.body.querySelectorAll('[data-testid="finestra-sposta-acconto"]')).toHaveLength(1);
        expect(document.body.querySelector('[data-testid="finestra-rimborsa-acconto"]')).toBeNull();
        w.unmount();
        document.body.innerHTML = '';
        axiosGet.mockReset();
        const v = mount(CreditiDaCompensareWidget, { attachTo: document.body, props: { condominioId: 302, crediti: [senzaQuote] } });
        await v.get('[data-testid="rimborsa-acconto"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelectorAll('[data-testid="finestra-rimborsa-acconto"]')).toHaveLength(1);
        v.unmount();
        document.body.innerHTML = '';
    });

    test('nell\'elenco intero («Mostra tutte») la riga ha gli stessi due pulsanti, e la finestra è una sola', async () => {
        axiosGet.mockResolvedValue({ data: { persona: { id: 2019, nome: 'Anna Bianchi' }, acconto: { gestione_id: 1292, gestione: 'Facciata 2025', saldo: 15000, anno_dopo: 0, utile: 15000, data: null, data_formattata: null, senza_quote: true },
            destinazioni: [], casse: [], oggi: '2026-12-12', rifiuto_sposta: null } });
        const crediti = [senzaQuote, ...Array.from({ length: 8 }, (_, i) => credito(i + 20))];
        const w = mount(CreditiDaCompensareWidget, { attachTo: document.body, props: { condominioId: 302, crediti } });
        await w.get('[data-testid="mostra-tutte-crediti"]').trigger('click');
        await flushPromises();
        const nellElenco = document.body.querySelector('[data-testid="finestra-crediti"]') as HTMLElement;
        (nellElenco.querySelector('[data-testid="sposta-acconto"]') as HTMLElement).click();
        await flushPromises();
        expect(document.body.querySelectorAll('[data-testid="finestra-sposta-acconto"]')).toHaveLength(1);
        w.unmount();
        document.body.innerHTML = '';
    });

    test('la stessa persona con un credito e un acconto: due righe, senza chiavi uguali', () => {
        const w = mount(CreditiDaCompensareWidget, { props: { crediti: [credito(9), acconto] } });
        expect(w.findAll('[data-testid="riga-credito"]')).toHaveLength(2);
        expect(w.findAll('[data-testid="badge-acconto"]')).toHaveLength(1);
    });
});
