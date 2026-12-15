// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Sposta l'acconto di …» (Coda 1078, bozza 2), con i dati della forma esatta del server: le rate si riempiono nell'ordine in cui arrivano, il massimo è
 * l'utile e non oltre quanto resta da pagare, il piede dice quanto resta nella gestione dell'acconto. Il rifiuto di una destinazione e quello di «Sposta»
 * stanno nel riquadro arancio con il pulsante spento; la data è il campo del giorno del programma, non quello del browser.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
let modulo: any = null;
vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        modulo = reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn(), transform: vi.fn() });
        return modulo;
    },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}?${Object.values(p).join('-')}`;

const Finestra = (await import('./FinestraSpostaAcconto.vue')).default;

const rata = (id: number, numero: number, scadenza: string, residuo = 9000) => ({ rata_id: id, rata_quote_id: 10 + id, numero, piano: 'Rate ordinarie 2026', scadenza, importo: 9000, residuo });
const destinazioneConRate = {
    gestione_id: 1291, nome: 'Contabilità generale', esercizio: 'Esercizio 2026', rate_non_emesse: false, rifiuto: null, da_pagare: 18000,
    rate: [rata(1, 1, '2026-03-01'), rata(2, 2, '2026-06-01')],
};
const destinazioneSenzaRate = { gestione_id: 1293, nome: 'Cortile', esercizio: 'Esercizio 2026', rate_non_emesse: false, rifiuto: null, da_pagare: 0, rate: [] };
const destinazioneNonEmessa = { gestione_id: 1294, nome: 'Tetto', esercizio: 'Esercizio 2026', rate_non_emesse: true,
    rifiuto: 'In Tetto Anna Bianchi ha rate non ancora emesse: emettile prima, poi sposta l\'acconto.', da_pagare: 0, rate: [] };
const dati = (extra: Record<string, unknown> = {}) => ({
    persona: { id: 2019, nome: 'Anna Bianchi' },
    acconto: { gestione_id: 1292, gestione: 'Facciata 2025', saldo: 15000, anno_dopo: 0, utile: 15000, data: '2025-06-10', data_formattata: '10/06/2025', senza_quote: true },
    destinazioni: [destinazioneConRate],
    casse: [{ id: 7, nome: 'Conto corrente condominiale', tipo: 'banca', saldo: 1165000 }],
    oggi: '2026-12-12',
    rifiuto_sposta: null,
    ...extra,
});

let w: VueWrapper | null = null;
const monta = async (risposta: unknown) => {
    axiosGet.mockResolvedValue({ data: risposta });
    w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 302, anagraficaId: 2019, gestioneId: 1292 } });
    await flushPromises();
};
afterEach(() => { w?.unmount(); w = null; axiosGet.mockReset(); axiosPost.mockReset(); document.body.innerHTML = ''; });
const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const uno = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`);
const testo = (id: string) => pulito(uno(id)?.textContent);
const tutti = (id: string) => [...document.body.querySelectorAll<HTMLElement>(`[data-testid="${id}"]`)];
const conferma = () => uno('sposta-conferma') as HTMLButtonElement;

describe('con rate da pagare nella destinazione', () => {
    test('legge i dati all\'apertura dalla rotta della finestra e scrive il titolo e il sottotitolo', async () => {
        await monta(dati());
        expect(axiosGet).toHaveBeenCalledWith('/gestionale.anagrafiche.acconti.finestra?302-2019-1292');
        expect(pulito(document.body.querySelector('[role="dialog"] h2')?.textContent)).toBe('Sposta l\'acconto di Anna Bianchi');
        expect(testo('sposta-sottotitolo')).toBe('€ 150,00 nella gestione Facciata 2025, dove non ha quote. Versato il 10/06/2025.');
    });

    test('le rate sono riempite nell\'ordine del server: la prima intera «Pagata», la seconda per il resto con quanto resta', async () => {
        await monta(dati({ destinazioni: [destinazioneConRate] }));
        const righe = tutti('sposta-rata');
        expect(righe.map((r) => pulito(r.textContent))).toEqual([
            'Rata 1 · 01/03/2026 · € 90,00€ 90,00Pagata',
            'Rata 2 · 01/06/2026 · € 90,00€ 60,00restano € 30,00',
        ]);
        expect(testo('sposta-aiuto-gestione')).toBe('Le gestioni aperte del condominio. Qui Anna Bianchi ha 2 rate emesse da pagare, € 180,00.');
    });

    test('il massimo è l\'utile; l\'importo parte dal massimo; il piede dice quanto resta e il pulsante porta la cifra', async () => {
        await monta(dati());
        expect(testo('sposta-massimo')).toBe('Al massimo € 150,00');
        expect(centesimiDaImporto(modulo.importo)).toBe(15000);
        expect(modulo.gestione_id).toBe(1291);
        expect(testo('sposta-riepilogo')).toBe('Nella gestione Facciata 2025 restano € 0,00');
        expect(pulito(conferma().textContent)).toBe('Sposta € 150,00');
        expect(conferma().disabled).toBe(false);
    });

    test('il massimo non va oltre quanto resta da pagare: con € 250,00 e rate da € 180,00 è € 180,00', async () => {
        await monta(dati({ acconto: { ...dati().acconto, saldo: 25000, utile: 25000 } }));
        expect(testo('sposta-massimo')).toBe('Al massimo € 180,00');
        expect(centesimiDaImporto(modulo.importo)).toBe(18000);
        expect(testo('sposta-riepilogo')).toBe('Nella gestione Facciata 2025 restano € 70,00');
    });

    test('un importo più piccolo ridistribuisce le rate e cambia il piede; uno più grande del massimo spegne il pulsante', async () => {
        await monta(dati());
        modulo.importo = '100,00';
        await nextTick();
        expect(tutti('sposta-rata').map((r) => pulito(r.textContent))).toEqual([
            'Rata 1 · 01/03/2026 · € 90,00€ 90,00Pagata',
            'Rata 2 · 01/06/2026 · € 90,00€ 10,00restano € 80,00',
        ]);
        expect(testo('sposta-riepilogo')).toBe('Nella gestione Facciata 2025 restano € 50,00');
        modulo.importo = '150,01';
        await nextTick();
        expect(conferma().disabled).toBe(true);
    });

    test('la data è il campo del giorno del programma, con oggi, e non un campo del browser', async () => {
        await monta(dati());
        expect(w!.findComponent(CampoGiorno).exists()).toBe(true);
        expect(document.body.querySelector('input[type="date"]')).toBeNull();
        expect(testo('sposta-data')).toBe('12/12/2026');
        expect(modulo.giorno).toBe('2026-12-12');
    });

    test('«Sposta» manda gestione, importo, data e nota alla rotta dello spostamento, e a fatto chiude la finestra', async () => {
        await monta(dati());
        conferma().click();
        await nextTick();
        expect(modulo.post).toHaveBeenCalledTimes(1);
        const [url, opzioni] = modulo.post.mock.calls[0];
        expect(url).toBe('/gestionale.anagrafiche.acconti.sposta?302-2019-1292');
        expect(modulo.gestione_id).toBe(1291);
        opzioni.onSuccess();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

describe('senza rate e con i rifiuti', () => {
    test('senza rate la frase dice che resta un acconto, e la lista delle rate non c\'è', async () => {
        await monta(dati({ destinazioni: [destinazioneSenzaRate] }));
        expect(testo('sposta-senza-rate')).toBe('In una gestione dove non ha rate, l\'acconto resta un acconto lì, e la prima emissione propone di scalarlo.');
        expect(uno('sposta-rate')).toBeNull();
        expect(testo('sposta-massimo')).toBe('Al massimo € 150,00');
        expect(conferma().disabled).toBe(false);
    });

    test('una destinazione con rate non emesse: la frase del server nel riquadro arancio, il pulsante spento', async () => {
        await monta(dati({ destinazioni: [destinazioneNonEmessa] }));
        expect(testo('rifiuto-destinazione')).toBe(destinazioneNonEmessa.rifiuto);
        expect(uno('rifiuto-destinazione')!.className).toContain('border-amber-200');
        expect(conferma().disabled).toBe(true);
        expect(testo('sposta-massimo')).toBe('Al massimo € 0,00');
    });

    test('di due destinazioni, una rifiutata e una buona, parte la buona', async () => {
        await monta(dati({ destinazioni: [destinazioneNonEmessa, destinazioneSenzaRate] }));
        expect(modulo.gestione_id).toBe(1293);
        expect(uno('rifiuto-destinazione')).toBeNull();
    });

    test('«Sposta» rifiutato dal server (utile a 0, nessuna altra gestione): la frase nel riquadro arancio, niente campi, pulsante spento', async () => {
        await monta(dati({ destinazioni: [], rifiuto_sposta: 'È un versamento per le rate dell\'anno dopo: si può solo rimborsare.' }));
        expect(testo('rifiuto-sposta')).toBe('È un versamento per le rate dell\'anno dopo: si può solo rimborsare.');
        expect(uno('sposta-importo')).toBeNull();
        expect(conferma().disabled).toBe(true);
    });
});

describe('gli errori del server', () => {
    test('quello della chiave «acconto» sta nel riquadro arancio; quello di un campo in rosso sotto il campo', async () => {
        await monta(dati());
        modulo.errors = { acconto: 'Il saldo dell\'acconto è cambiato.', importo: 'L\'importo supera il saldo.' };
        await nextTick();
        expect(testo('sposta-rifiuto-del-server')).toBe('Il saldo dell\'acconto è cambiato.');
        expect(uno('sposta-rifiuto-del-server')!.className).toContain('border-amber-200');
        expect(testo('errore-importo')).toBe('L\'importo supera il saldo.');
        expect(uno('errore-importo')!.className).toContain('text-rose-700');
    });

    test('se la lettura fallisce lo dice nel riquadro arancio e il pulsante resta spento', async () => {
        axiosGet.mockRejectedValue(new Error('no'));
        w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 302, anagraficaId: 2019, gestioneId: 1292 } });
        await flushPromises();
        expect(testo('sposta-errore-lettura')).toContain('Non riesco a leggere l\'acconto');
        expect(conferma().disabled).toBe(true);
    });
});

describe('la forma', () => {
    test('segue lo standard delle finestre: gruppi, piede, pulsanti da 30 px, tema scuro, importo e data uno sotto l\'altro sul telefono', async () => {
        await monta(dati());
        const titoli = tutti('sposta-che-cosa-paga').length + document.body.querySelectorAll('p.font-semibold').length;
        expect(titoli).toBeGreaterThan(0);
        expect(pulito(document.body.textContent)).toContain('Dove va');
        expect(pulito(document.body.textContent)).toContain('Che cosa paga');
        expect(pulito(document.body.textContent)).toContain('Quanto e quando');
        expect(pulito(document.body.textContent)).toContain('Nota (facoltativa)');
        expect(conferma().className).toContain('h-[30px]');
        expect((uno('sposta-annulla') as HTMLElement).className).toContain('h-[30px]');
        expect(document.body.querySelector('[class*="dark:"]')).not.toBeNull();
        expect(uno('sposta-data')!.closest('.grid')!.className).toContain('grid-cols-1');
        expect(uno('sposta-data')!.closest('.grid')!.className).toContain('sm:grid-cols-2');
    });
});

// Lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, R1: «Sulle rate di oggi» arriva al server come una scelta detta, e dopo un rifiuto
// la finestra rilegge la proposta che non era riuscita a leggere.
describe('la scelta fra «Rimetti in ordine» e «Sulle rate di oggi» detta al server', () => {
    const rataOrdine = (numero: number) => ({ rata_id: numero, numero, descrizione: `Rata n.${numero}`, scadenza: '2026-11-20', gestione_id: 1291, gestione: 'Contabilità generale', importo: 9000 });
    const proposta = {
        persona: { id: 2019, nome: 'Anna Bianchi' }, nuovo: null, rate: [], impronta: 'c'.repeat(64), gestioni: ['Contabilità generale'], restano: [], interessi: null,
        spostati: [{ scrittura_id: 44, protocollo: 'INC-2026-0044', data: '2026-12-01', importo: 9000, prima: [rataOrdine(1)], dopo: [rataOrdine(2)],
            parte_in_piu_prima: 0, parte_in_piu_dopo: 0, gestioni_prima: ['Contabilità generale'], gestioni_dopo: ['Contabilità generale'], cambia_gestione: false }],
    };
    const conLaData = async (giorno: string) => {
        modulo.giorno = giorno;
        await nextTick();
        await new Promise((r) => setTimeout(r, 450));
        await flushPromises();
    };

    test('con «Sulle rate di oggi» scelta, «Sposta» manda sulle_rate_di_oggi e non «Rimetti in ordine»', async () => {
        await monta(dati());
        axiosPost.mockResolvedValue({ data: { ordine: proposta } });
        await conLaData('2026-11-25');
        expect(uno('sposta-ordine-date')).not.toBeNull();
        expect(conferma().disabled).toBe(true);

        (uno('sposta-ordine-oggi')!.querySelector('input') as HTMLInputElement).dispatchEvent(new Event('change'));
        await flushPromises();
        conferma().click();
        await flushPromises();

        expect(modulo.post).toHaveBeenCalledTimes(1);
        expect(modulo.sulle_rate_di_oggi).toBe(true);
        expect(modulo.rimetti_in_ordine).toBe(false);
    });

    test('una proposta nuova (un\'altra data) chiede la scelta di nuovo', async () => {
        await monta(dati());
        axiosPost.mockResolvedValue({ data: { ordine: proposta } });
        await conLaData('2026-11-25');
        (uno('sposta-ordine-oggi')!.querySelector('input') as HTMLInputElement).dispatchEvent(new Event('change'));
        await flushPromises();
        expect(conferma().disabled).toBe(false);

        axiosPost.mockResolvedValue({ data: { ordine: { ...proposta, impronta: 'd'.repeat(64) } } });
        await conLaData('2026-11-24');
        expect(conferma().disabled).toBe(true);
    });

    test('se la proposta non si era potuta leggere e il server rifiuta, la finestra la rilegge e mostra le due scelte', async () => {
        await monta(dati());
        axiosPost.mockRejectedValue(new Error('timeout'));
        await conLaData('2026-11-25');
        expect(uno('sposta-ordine-date')).toBeNull();
        conferma().click();
        await flushPromises();
        expect(modulo.post).toHaveBeenCalledTimes(1);
        expect(modulo.sulle_rate_di_oggi).toBe(false);

        axiosPost.mockResolvedValue({ data: { ordine: proposta } });
        modulo.post.mock.calls[0][1].onError({ acconto: 'Anna Bianchi ha un versamento registrato con una data dopo il 25/11/2026: …' });
        await flushPromises();
        expect(uno('sposta-ordine-date')).not.toBeNull();
    });
});
