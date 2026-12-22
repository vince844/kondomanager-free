// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1104, decisione 1409: nella pagina dei saldi iniziali, da due gestioni in su, un riquadro solo che somma e «Vedi le N gestioni», che apre il cassetto.
 * Il caso della bozza (`docs/design/saldi_cassetto_bozza.html`): Contabilità generale con 3 debiti, € 2.246,00, e un credito di € 80,00; Tetto 2025 con 2 debiti,
 * € 1.250,00, uno dell'esercizio 2025; Riscaldamento 2025/26 con 2 saldi col lucchetto, € 310,00, sugli Interni 3 e 7. Con una gestione sola la pagina resta com'è.
 *
 * Cosa resta scoperto: il server (le cifre sono di `SaldoInizialeController`, provate altrove), il tema scuro, la prova a video.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), reload: vi.fn(), patch: vi.fn(), get: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}${parametri?.gestione_id ? `?esercizio=${parametri.esercizio}&origine=${parametri.origine}&gestione_id=${parametri.gestione_id}` : ''}`;
// jsdom non ha `scrollIntoView`: la spia dice se la pagina scende sull'unità aperta dal cassetto.
const scende = vi.fn();
(Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scende;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const SaldiList = (await import('@/pages/gestionale/saldi/SaldiList.vue')).default;

const IMMOBILI = [
    { id: 3, nome: 'Interno 3', interno: '3', saldi: [], anagrafiche: [] },
    { id: 7, nome: 'Interno 7', interno: '7', saldi: [], anagrafiche: [] },
];
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' }, StrutturaLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' },
    SaldiGuide: true, DichiaraOrigineDialog: true, Head: { template: '<span />' },
    SaldiDetailPanel: { name: 'SaldiDetailPanel', props: ['immobile'], template: '<div data-testid="pannello">{{ immobile.nome }}</div>' },
};

const INCASSABILI = [
    { gestione_id: 1, gestione: 'Contabilità generale', numero: 4, totale: 216600 },
    { gestione_id: 2, gestione: 'Tetto 2025', numero: 2, totale: 125000, altri_esercizi: [{ esercizio: 'Esercizio 2025', numero: 1, totale: 45000 }] },
];
const PER_SEGNO = [
    { gestione_id: 1, numero_debiti: 3, totale_debiti: 224600, numero_crediti: 1, totale_crediti: 8000 },
    { gestione_id: 2, numero_debiti: 2, totale_debiti: 125000, numero_crediti: 0, totale_crediti: 0 },
];
const LUCCHETTI = [{ gestione_id: 3, gestione: 'Riscaldamento 2025/26', numero: 2, totale: 31000, unita: [{ immobile_id: 3, nome: 'Interno 3' }, { immobile_id: 7, nome: 'Interno 7' }] }];
const BOZZA = { saldi_incassabili: INCASSABILI, saldi_incassabili_per_segno: PER_SEGNO, saldi_col_lucchetto_senza_piano: LUCCHETTI };

let pagina: VueWrapper | null = null;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

async function monta(extra: Record<string, unknown>) {
    pagina = mount(SaldiList, {
        attachTo: document.body,
        props: { condominio: { id: 28, nome: 'Via dei Tigli 4' } as never, condomini: [], esercizio: { id: 41, nome: 'Esercizio 2026' }, immobili: IMMOBILI as never, gestioni: [], ...extra },
        global: { stubs },
    });
    await flushPromises();
}

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
const uno = (testid: string) => document.body.querySelector(`[data-testid="${testid}"]`) as HTMLElement | null;
// Il testo di una riga paragrafo per paragrafo: `textContent` attacca il nome della gestione alla frase.
const perParagrafi = (el: HTMLElement) => [...el.children].map((c) => normalizza(c.textContent)).join(' ');
const tutti = (testid: string) => [...document.body.querySelectorAll(`[data-testid="${testid}"]`)] as HTMLElement[];
const apriCassetto = async () => {
    uno('apri-cassetto-saldi')!.click();
    await flushPromises();
};

describe('da due gestioni in su: un riquadro solo e il cassetto (Coda 1104)', () => {
    test('il riquadro somma con le parole della bozza, e i riquadri di ogni gestione non ci sono', async () => {
        await monta(BOZZA);

        expect(tutti('saldi-incassabili')).toHaveLength(0);
        expect(tutti('saldi-col-lucchetto')).toHaveLength(0);
        const t = normalizza(uno('saldi-delle-gestioni')!.textContent);
        expect(t).toContain('Saldi iniziali · 3 gestioni');
        expect(t).toContain('In 2 gestioni ci sono 5 saldi non ancora in un piano rate: € 3.496,00 da incassare. Un altro è a credito, € 80,00.');
        expect(t).toContain('In 1 gestione ci sono 2 saldi col lucchetto, € 310,00, che nessun piano rate tiene.');
        expect(normalizza(uno('apri-cassetto-saldi')!.textContent)).toBe('Vedi le 3 gestioni');
        // Chiuso di serie.
        expect(uno('cassetto-saldi')).toBeNull();
    });

    test('il cassetto: una riga per gestione con la sua frase e il suo pulsante, poi i lucchetti a parte', async () => {
        await monta(BOZZA);
        await apriCassetto();

        const cassetto = normalizza(uno('cassetto-saldi')!.textContent);
        expect(cassetto).toContain('Saldi iniziali non ancora in un piano rate');
        expect(cassetto).toContain('Esercizio 2026 · 3 gestioni');
        expect(normalizza(uno('cassetto-saldi-incassabili')!.querySelector('p')!.textContent)).toBe('Da rendere incassabili · € 3.496,00');

        const righe = tutti('cassetto-gestione-incassabile');
        expect(righe).toHaveLength(2);
        expect(perParagrafi(righe[0])).toBe('Contabilità generale 3 saldi non sono ancora in un piano rate: € 2.246,00 da incassare. Un altro è a credito, € 80,00: lo scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti. Rendi incassabili questi saldi');
        expect(perParagrafi(righe[1])).toBe('Tetto 2025 2 saldi non sono ancora in un piano rate: € 1.250,00 da incassare. di cui 1 saldo, € 450,00, dell\'esercizio 2025: nella creazione del piano è a parte, e il piano lo prende se resta spuntato. Rendi incassabili questi saldi');
        // Il pulsante porta alla creazione del piano di quella gestione, come oggi.
        expect(righe.map((r) => r.querySelector('a')!.getAttribute('href'))).toEqual([
            '/gestionale.esercizi.piani-rate.create?esercizio=41&origine=saldi&gestione_id=1', '/gestionale.esercizi.piani-rate.create?esercizio=41&origine=saldi&gestione_id=2']);

        const chiusi = tutti('cassetto-gestione-col-lucchetto');
        expect(chiusi).toHaveLength(1);
        expect(perParagrafi(chiusi[0])).toBe('Riscaldamento 2025/26 2 saldi col lucchetto, € 310,00, che nessun piano rate tiene. Nessuna rata li chiede. Si riaprono dalle unità, dal lucchetto: Interno 3, Interno 7');
        expect(normalizza(uno('piede-cassetto-saldi')!.textContent)).toBe('Un saldo si incassa solo dentro una rata. Cliccando un\'unità, il cassetto si chiude e la pagina apre quell\'unità.');
    });

    test('il nome di un\'unità chiude il cassetto e apre l\'unità nella pagina', async () => {
        await monta(BOZZA);
        await apriCassetto();
        expect(uno('pannello')).toBeNull();

        scende.mockClear();
        uno('cassetto-unita-7')!.click();
        await flushPromises();

        expect(uno('cassetto-saldi')).toBeNull();
        expect(normalizza(uno('pannello')!.textContent)).toBe('Interno 7');
        expect(scende).toHaveBeenCalled();
    });

    test('Esc chiude il cassetto', async () => {
        await monta(BOZZA);
        await apriCassetto();

        uno('cassetto-saldi')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await flushPromises();

        expect(uno('cassetto-saldi')).toBeNull();
    });

    test('«Chiudi» chiude il cassetto', async () => {
        await monta(BOZZA);
        await apriCassetto();

        uno('chiudi-cassetto-saldi')!.click();
        await flushPromises();

        expect(uno('cassetto-saldi')).toBeNull();
    });

    test('solo crediti in una gestione: la riga del cassetto senza pulsante', async () => {
        await monta({ ...BOZZA, saldi_incassabili_per_segno: [PER_SEGNO[0], { gestione_id: 2, numero_debiti: 0, totale_debiti: 0, numero_crediti: 2, totale_crediti: 125000 }] });
        await apriCassetto();

        const righe = tutti('cassetto-gestione-incassabile');
        expect(righe[1].querySelector('a')).toBeNull();
        expect(normalizza(righe[1].textContent)).toContain('2 saldi a credito non sono ancora in un piano rate: € 1.250,00. Li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
    });

    test('una gestione con soli crediti va in fondo al gruppo, dopo quelle da rendere incassabili', async () => {
        await monta({ ...BOZZA, saldi_incassabili_per_segno: [{ gestione_id: 1, numero_debiti: 0, totale_debiti: 0, numero_crediti: 1, totale_crediti: 8000 }, PER_SEGNO[1]] });
        await apriCassetto();

        const righe = tutti('cassetto-gestione-incassabile');
        expect(righe.map((r) => normalizza(r.querySelector('p')!.textContent))).toEqual(['Tetto 2025', 'Contabilità generale']);
        expect(righe[1].querySelector('a')).toBeNull();
    });

    test('la pagina senza la divisione per segno: il netto a credito di una gestione non si scala dal debito di un\'altra', async () => {
        await monta({ saldi_incassabili: [{ gestione_id: 1, gestione: 'A', numero: 2, totale: 10000 }, { gestione_id: 2, gestione: 'B', numero: 1, totale: -3000 }] });

        expect(normalizza(uno('frase-delle-gestioni')!.textContent))
            .toBe('In 1 gestione ci sono 2 saldi non ancora in un piano rate: € 100,00 da incassare. Un altro è a credito, € 30,00.');
    });

    test('l\'esercizio terminato, con i lucchetti di due gestioni: il riquadro grigio, nel cassetto solo i lucchetti', async () => {
        await monta({ terminato: true, frase_del_terminato: 'Nel terminato i saldi si correggono.', saldi_incassabili: [],
            saldi_col_lucchetto_senza_piano: [LUCCHETTI[0], { gestione_id: 4, gestione: 'Ordinaria', numero: 1, totale: -1200, unita: [{ immobile_id: 3, nome: 'Interno 3' }] }] });

        const riquadro = uno('saldi-delle-gestioni')!;
        expect(riquadro.className).toContain('bg-slate-50');
        expect(uno('frase-delle-gestioni')).toBeNull();
        expect(normalizza(uno('lucchetto-delle-gestioni')!.textContent)).toBe('In 2 gestioni ci sono 3 saldi col lucchetto, € 310,00, e € 12,00 a credito, che nessun piano rate tiene.');

        await apriCassetto();
        expect(uno('cassetto-saldi-incassabili')).toBeNull();
        expect(tutti('cassetto-gestione-col-lucchetto')).toHaveLength(2);
        expect(normalizza(uno('piede-cassetto-saldi')!.textContent)).toBe('Cliccando un\'unità, il cassetto si chiude e la pagina apre quell\'unità.');
    });
});

describe('con una gestione sola la pagina resta com\'è', () => {
    test('un riquadro, la sua frase e il suo pulsante; niente cassetto', async () => {
        await monta({ saldi_incassabili: [INCASSABILI[0]], saldi_incassabili_per_segno: [PER_SEGNO[0]] });

        expect(tutti('saldi-incassabili')).toHaveLength(1);
        expect(uno('saldi-delle-gestioni')).toBeNull();
        expect(uno('apri-cassetto-saldi')).toBeNull();
        expect(normalizza(uno('saldi-incassabili')!.textContent)).toContain('Rendi incassabili questi saldi');
    });

    test('la stessa gestione con saldi da incassare e col lucchetto conta una volta: i due riquadri di oggi', async () => {
        await monta({ saldi_incassabili: [INCASSABILI[0]], saldi_incassabili_per_segno: [PER_SEGNO[0]], saldi_col_lucchetto_senza_piano: [{ ...LUCCHETTI[0], gestione_id: 1, gestione: 'Contabilità generale' }] });

        expect(tutti('saldi-incassabili')).toHaveLength(1);
        expect(tutti('saldi-col-lucchetto')).toHaveLength(1);
        expect(uno('saldi-delle-gestioni')).toBeNull();
    });
});
